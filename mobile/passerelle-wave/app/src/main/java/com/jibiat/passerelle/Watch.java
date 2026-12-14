package com.jibiat.passerelle;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.app.Service;
import android.content.ComponentName;
import android.content.Context;
import android.content.Intent;
import android.content.IntentFilter;
import android.content.pm.PackageManager;
import android.media.AudioAttributes;
import android.media.AudioManager;
import android.media.MediaPlayer;
import android.media.RingtoneManager;
import android.net.Uri;
import android.os.BatteryManager;
import android.os.Build;
import android.os.Handler;
import android.os.IBinder;
import android.os.Looper;
import android.os.PowerManager;
import android.os.Vibrator;
import android.provider.Settings;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/**
 * Service permanent du téléphone des paiements. Toutes les 30 secondes, il envoie à Jibiat le signe de vie du
 * téléphone (batterie, branchement, accès aux notifications) ; la réponse donne les paiements qui attendent une
 * décision. Tant qu'il y en a, le téléphone sonne comme un réveil (canal « alarme », même en silencieux) et affiche
 * l'écran d'alarme, jusqu'à la réponse (Reçu, Non reçu) ou « Je m'en occupe » (silence de cinq minutes).
 */
public class Watch extends Service {

    static final long SNOOZE_MS = 5 * 60_000;

    private static final long BEAT_MS = 30_000;
    private static final String CHANNEL_SERVICE = "service";
    private static final String CHANNEL_ALARM = "alarm";
    private static final int NOTE_SERVICE = 1;
    private static final int NOTE_ALARM = 2;
    private static final long[] VIBRATION = {0, 900, 500, 900, 500};
    /** Type « usage particulier » du service permanent (Android 14 et plus) */
    private static final int TYPE_SPECIAL_USE = 0x40000000;

    private static final ExecutorService WORKER = Executors.newSingleThreadExecutor();
    private static final Handler MAIN = new Handler(Looper.getMainLooper());

    /** Paiements qui attendent une décision, d'après la dernière réponse de Jibiat */
    private static volatile JSONArray alarms = new JSONArray();
    /** Dernier signe de vie accepté par Jibiat (0 : jamais) */
    private static volatile long lastBeatAt = 0;
    private static volatile Runnable listener;
    private static boolean running = false;

    private PowerManager.WakeLock wakeLock;
    private MediaPlayer player;
    private boolean testing = false;

    private final Runnable tick = new Runnable() {
        @Override
        public void run() {
            beat();
            MAIN.postDelayed(this, BEAT_MS);
        }
    };

    /** Démarre le service (ouverture de l'application, démarrage du téléphone, accès aux notifications rétabli) */
    static void start(Context context) {
        if (!Outbox.linked(context)) {
            return;
        }
        try {
            Intent intent = new Intent(context, Watch.class);
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
                context.startForegroundService(intent);
            } else {
                context.startService(intent);
            }
        } catch (Exception e) {
            // Android refuse un démarrage en arrière-plan : le service repartira à l'ouverture de l'application
            Outbox.journal(context, "Surveillance non démarrée : ouvrez l'application.");
        }
    }

    /** Bouton « Essayer la sonnerie » : dix secondes de sonnerie */
    static void test(Context context) {
        context.startService(new Intent(context, Watch.class).setAction("test"));
    }

    /** Signe de vie tout de suite (après une décision, un « Je m'en occupe ») */
    static void refresh(Context context) {
        try {
            context.startService(new Intent(context, Watch.class).setAction("beat"));
        } catch (Exception ignored) {
        }
    }

    static boolean running() {
        return running;
    }

    static long lastBeatAt() {
        return lastBeatAt;
    }

    static void listen(Runnable onChange) {
        listener = onChange;
    }

    /** Paiements qui doivent sonner maintenant (ceux mis en silence attendent la fin de leurs cinq minutes) */
    static JSONArray ringing(Context context) {
        JSONArray due = new JSONArray();
        JSONArray all = alarms;
        long now = System.currentTimeMillis();
        for (int i = 0; i < all.length(); i++) {
            JSONObject alarm = all.optJSONObject(i);
            if (alarm != null && Outbox.prefs(context).getLong("snooze_" + alarm.optString("id"), 0) < now) {
                due.put(alarm);
            }
        }
        return due;
    }

    static JSONArray waiting() {
        return alarms;
    }

    static void snooze(Context context, String id) {
        Outbox.prefs(context).edit().putLong("snooze_" + id, System.currentTimeMillis() + SNOOZE_MS).apply();
        refresh(context);
    }

    /** Décision prise sur ce téléphone : retirée tout de suite, sans attendre le prochain signe de vie */
    static void forget(Context context, String id) {
        JSONArray kept = new JSONArray();
        JSONArray all = alarms;
        for (int i = 0; i < all.length(); i++) {
            JSONObject alarm = all.optJSONObject(i);
            if (alarm != null && !alarm.optString("id").equals(id)) {
                kept.put(alarm);
            }
        }
        alarms = kept;
        refresh(context);
    }

    @Override
    public void onCreate() {
        super.onCreate();
        running = true;
        channels();
        foreground();
        PowerManager power = (PowerManager) getSystemService(Context.POWER_SERVICE);
        if (power != null) {
            // Le téléphone des paiements reste branché : le processeur ne s'endort pas entre deux signes de vie
            wakeLock = power.newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "passerelle:surveillance");
            wakeLock.setReferenceCounted(false);
            wakeLock.acquire();
        }
        MAIN.post(tick);
    }

    @Override
    public int onStartCommand(Intent intent, int flags, int startId) {
        foreground();
        String action = intent == null ? null : intent.getAction();
        if ("test".equals(action)) {
            testing = true;
            ring(true);
            MAIN.postDelayed(() -> {
                testing = false;
                apply();
            }, 10_000);
        } else if ("beat".equals(action)) {
            apply();
            beat();
        }
        return START_STICKY;
    }

    @Override
    public void onDestroy() {
        running = false;
        MAIN.removeCallbacks(tick);
        ring(false);
        if (wakeLock != null && wakeLock.isHeld()) {
            wakeLock.release();
        }
        super.onDestroy();
    }

    @Override
    public IBinder onBind(Intent intent) {
        return null;
    }

    // ----- Signe de vie -----

    private void beat() {
        final Context app = getApplicationContext();
        if (!Outbox.linked(app)) {
            return;
        }
        WORKER.execute(() -> {
            try {
                JSONObject body = new JSONObject();
                body.put("heartbeat", true);
                body.put("version", version(app));
                body.put("listener", listening(app));
                body.put("sms", app.checkSelfPermission(android.Manifest.permission.RECEIVE_SMS) == PackageManager.PERMISSION_GRANTED);
                Intent battery = app.registerReceiver(null, new IntentFilter(Intent.ACTION_BATTERY_CHANGED));
                if (battery != null) {
                    int level = battery.getIntExtra(BatteryManager.EXTRA_LEVEL, -1);
                    int scale = battery.getIntExtra(BatteryManager.EXTRA_SCALE, 100);
                    if (level >= 0 && scale > 0) {
                        body.put("battery", Math.round(level * 100f / scale));
                    }
                    body.put("charging", battery.getIntExtra(BatteryManager.EXTRA_PLUGGED, 0) != 0);
                }
                StringBuilder answer = new StringBuilder();
                int status = Outbox.post(app, body, answer);
                if (status == 200) {
                    lastBeatAt = System.currentTimeMillis();
                    JSONArray received = new JSONObject(answer.toString()).getJSONObject("data").optJSONArray("alarms");
                    alarms = received == null ? new JSONArray() : received;
                    Outbox.notePin(app, answer.toString());
                } else if (status == 401) {
                    Outbox.journal(app, Outbox.refusal(status, answer.toString()));
                }
                // 422 : serveur pas encore à jour (sans signe de vie), rien à faire
            } catch (Exception e) {
                Outbox.journal(app, "Signe de vie : serveur injoignable (" + e.getMessage() + ").");
            }
            // Notifications restées en file (réseau revenu)
            Outbox.flush(app);
            MAIN.post(this::apply);
        });
    }

    /** Version installée (celle du fichier APK) */
    static String version(Context context) {
        try {
            String name = context.getPackageManager().getPackageInfo(context.getPackageName(), 0).versionName;
            return name == null ? "" : name;
        } catch (Exception e) {
            return "";
        }
    }

    static boolean listening(Context context) {
        String enabled = Settings.Secure.getString(context.getContentResolver(), "enabled_notification_listeners");
        return enabled != null && enabled.contains(new ComponentName(context, WaveListener.class).flattenToString());
    }

    // ----- Sonnerie -----

    /** Sonne s'il reste un paiement à décider (hors silence), se tait sinon ; l'écran se met à jour */
    private void apply() {
        JSONArray due = ringing(this);
        ring(testing || due.length() > 0);
        NotificationManager manager = (NotificationManager) getSystemService(Context.NOTIFICATION_SERVICE);
        if (manager != null) {
            if (due.length() > 0) {
                manager.notify(NOTE_ALARM, alarmNotification(due));
                // Application à l'écran : l'alarme s'ouvre directement
                try {
                    startActivity(new Intent(this, AlarmActivity.class).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_SINGLE_TOP));
                } catch (Exception ignored) {
                    // En arrière-plan : la notification plein écran s'en charge
                }
            } else {
                manager.cancel(NOTE_ALARM);
            }
        }
        Runnable onChange = listener;
        if (onChange != null) {
            onChange.run();
        }
    }

    private void ring(boolean on) {
        Vibrator vibrator = (Vibrator) getSystemService(Context.VIBRATOR_SERVICE);
        if (!on) {
            if (player != null) {
                try {
                    player.stop();
                } catch (Exception ignored) {
                }
                player.release();
                player = null;
            }
            if (vibrator != null) {
                vibrator.cancel();
            }
            return;
        }
        if (player != null) {
            return;
        }
        try {
            // Volume du canal « alarme » au maximum : la sonnerie passe même en mode silencieux
            AudioManager audio = (AudioManager) getSystemService(Context.AUDIO_SERVICE);
            if (audio != null) {
                audio.setStreamVolume(AudioManager.STREAM_ALARM, audio.getStreamMaxVolume(AudioManager.STREAM_ALARM), 0);
            }
            Uri sound = RingtoneManager.getDefaultUri(RingtoneManager.TYPE_ALARM);
            if (sound == null) {
                sound = RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE);
            }
            player = new MediaPlayer();
            player.setAudioAttributes(new AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_ALARM)
                    .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build());
            player.setDataSource(this, sound);
            player.setLooping(true);
            player.prepare();
            player.start();
        } catch (Exception e) {
            player = null;
            Outbox.journal(this, "Sonnerie impossible : " + e.getMessage());
        }
        if (vibrator != null) {
            vibrator.vibrate(VIBRATION, 0);
        }
    }

    // ----- Notifications -----

    private void channels() {
        NotificationManager manager = (NotificationManager) getSystemService(Context.NOTIFICATION_SERVICE);
        if (manager == null || Build.VERSION.SDK_INT < Build.VERSION_CODES.O) {
            return;
        }
        NotificationChannel service = new NotificationChannel(CHANNEL_SERVICE, "Passerelle en service", NotificationManager.IMPORTANCE_LOW);
        service.setDescription("Indique que le téléphone transmet les paiements et donne de ses nouvelles à Jibiat");
        manager.createNotificationChannel(service);
        // La sonnerie est jouée par le service (canal « alarme ») : la notification elle-même reste muette
        NotificationChannel alarm = new NotificationChannel(CHANNEL_ALARM, "Paiements à valider", NotificationManager.IMPORTANCE_HIGH);
        alarm.setDescription("Affiche l'écran d'alarme quand un paiement attend une décision");
        alarm.setSound(null, null);
        alarm.setLockscreenVisibility(Notification.VISIBILITY_PUBLIC);
        manager.createNotificationChannel(alarm);
    }

    private void foreground() {
        Notification notification = builder(CHANNEL_SERVICE)
                .setContentTitle("Passerelle en service")
                .setContentText("Transmet les paiements et surveille ceux qui attendent une décision")
                .setOngoing(true)
                .setContentIntent(open(MainActivity.class, 1))
                .build();
        try {
            if (Build.VERSION.SDK_INT >= 34) {
                startForeground(NOTE_SERVICE, notification, TYPE_SPECIAL_USE);
            } else {
                startForeground(NOTE_SERVICE, notification);
            }
        } catch (Exception e) {
            Outbox.journal(this, "Service permanent refusé par Android : " + e.getMessage());
        }
    }

    private Notification alarmNotification(JSONArray due) {
        JSONObject first = due.optJSONObject(0);
        String title = first == null ? "Paiement à valider" : first.optString("title") + " : " + first.optString("amount");
        String text = first == null ? "" : first.optString("line");
        if (due.length() > 1) {
            text = "+ " + (due.length() - 1) + " autre(s) · " + text;
        }
        PendingIntent open = open(AlarmActivity.class, 2);
        Notification.Builder builder = builder(CHANNEL_ALARM)
                .setContentTitle(title)
                .setContentText(text)
                .setCategory(Notification.CATEGORY_ALARM)
                .setVisibility(Notification.VISIBILITY_PUBLIC)
                .setOngoing(true)
                .setOnlyAlertOnce(true)
                .setContentIntent(open)
                .setFullScreenIntent(open, true);
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) {
            builder.setPriority(Notification.PRIORITY_MAX);
        }
        return builder.build();
    }

    private Notification.Builder builder(String channel) {
        Notification.Builder builder = Build.VERSION.SDK_INT >= Build.VERSION_CODES.O ? new Notification.Builder(this, channel) : new Notification.Builder(this);
        return builder.setSmallIcon(R.drawable.ic_app);
    }

    private PendingIntent open(Class<?> activity, int request) {
        Intent intent = new Intent(this, activity).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_SINGLE_TOP);
        return PendingIntent.getActivity(this, request, intent, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
    }
}
