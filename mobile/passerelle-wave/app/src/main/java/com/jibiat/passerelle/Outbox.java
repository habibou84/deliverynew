package com.jibiat.passerelle;

import android.content.Context;
import android.content.SharedPreferences;
import android.os.Handler;
import android.os.Looper;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.Locale;
import java.util.TimeZone;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/**
 * File d'envoi vers Jibiat : chaque notification est gardée sur le téléphone jusqu'à ce que le serveur l'ait reçue
 * (réseau coupé : nouvel essai chaque minute). Le serveur reconnaît une notification déjà reçue.
 */
final class Outbox {

    private static final String PREFS = "passerelle";
    private static final String QUEUE = "queue";
    private static final String JOURNAL = "journal";
    private static final int MAX_QUEUE = 200;
    private static final int MAX_JOURNAL = 40;
    /** Nouveaux essais après un échec : vite d'abord (coupure brève du réseau), puis toutes les minutes */
    private static final long[] RETRY_MS = {5_000, 15_000, 60_000};

    private static final ExecutorService WORKER = Executors.newSingleThreadExecutor();
    private static final Handler MAIN = new Handler(Looper.getMainLooper());
    private static boolean retryPlanned = false;
    private static int failures = 0;

    private Outbox() {
    }

    static SharedPreferences prefs(Context context) {
        return context.getApplicationContext().getSharedPreferences(PREFS, Context.MODE_PRIVATE);
    }

    /** Code de liaison de la console : « https://…/api/webhooks/wave-notifications#jeton » */
    static boolean saveCode(Context context, String code) {
        String[] parts = code.trim().split("#", 2);
        if (parts.length != 2 || !parts[0].startsWith("https://") || parts[1].trim().length() < 20) {
            return false;
        }
        // Nouvelle liaison : nouvelle clé du téléphone, le code de validation et les signatures de Wave repartent de zéro
        Device.reset();
        WaveSource.forget(context);
        prefs(context).edit().putString("url", parts[0].trim()).putString("token", parts[1].trim())
                .remove("pin_set").remove("clock_offset").apply();
        return true;
    }

    static boolean linked(Context context) {
        return prefs(context).getString("token", null) != null;
    }

    static String server(Context context) {
        String url = prefs(context).getString("url", null);
        return url == null ? null : Uri.host(url);
    }

    static synchronized void add(Context context, String key, String title, String text, long postedAt) {
        try {
            JSONArray queue = new JSONArray(prefs(context).getString(QUEUE, "[]"));
            JSONObject item = new JSONObject();
            item.put("key", key);
            item.put("title", title.length() > 200 ? title.substring(0, 200) : title);
            item.put("text", text.length() > 2000 ? text.substring(0, 2000) : text);
            item.put("posted_at", iso(postedAt));
            // Android signale deux fois la même notification : une seule dans la file
            for (int i = 0; i < queue.length(); i++) {
                JSONObject other = queue.getJSONObject(i);
                if (other.optString("key").equals(key) && other.optString("text").equals(item.getString("text"))) {
                    return;
                }
            }
            queue.put(item);
            while (queue.length() > MAX_QUEUE) {
                queue.remove(0);
            }
            prefs(context).edit().putString(QUEUE, queue.toString()).apply();
        } catch (Exception e) {
            journal(context, "Notification non gardée : " + e.getMessage());
        }
    }

    static void flush(Context context) {
        final Context app = context.getApplicationContext();
        WORKER.execute(() -> send(app));
    }

    /** Bouton « Essayer » : le serveur répond-il avec ce code ? */
    static void test(Context context, final Runnable done) {
        final Context app = context.getApplicationContext();
        WORKER.execute(() -> {
            try {
                JSONObject body = new JSONObject();
                body.put("test", true);
                StringBuilder answer = new StringBuilder();
                int status = post(app, body, answer);
                if (status == 200) {
                    notePin(app, answer.toString());
                }
                journal(app, status == 200 ? "Essai réussi : Jibiat reconnaît ce téléphone." : refusal(status, answer.toString()));
            } catch (Exception e) {
                journal(app, "Essai impossible (" + e.getMessage() + ").");
            }
            MAIN.post(done);
        });
    }

    private static void send(Context context) {
        if (!linked(context)) {
            return;
        }
        while (true) {
            JSONObject item = first(context);
            if (item == null) {
                return;
            }
            try {
                StringBuilder answer = new StringBuilder();
                int status = post(context, item, answer);
                if (status == 200) {
                    failures = 0;
                    remove(context, item);
                    journal(context, outcome(answer.toString()) + " " + shorten(item.optString("text")));
                    announce(context, answer.toString(), item.optString("text"));
                } else if (status == 422) {
                    // Notification que le serveur ne peut pas lire : inutile de la renvoyer
                    remove(context, item);
                    journal(context, "Refusée par Jibiat : " + shorten(item.optString("text")));
                } else if (status == 401) {
                    // Code refusé : réessayer vite n'y change rien
                    failures = RETRY_MS.length;
                    journal(context, refusal(status, answer.toString()));
                    retryLater(context);
                    return;
                } else {
                    journal(context, "Jibiat a répondu " + status + ", nouvel essai dans " + nextRetry() + ".");
                    retryLater(context);
                    return;
                }
            } catch (Exception e) {
                journal(context, "Serveur injoignable, nouvel essai dans " + nextRetry() + " (" + e.getMessage() + ").");
                retryLater(context);
                return;
            }
        }
    }

    /**
     * Envoi signé par la clé de ce téléphone (heure et contenu). $answer reçoit la réponse du serveur, quel que soit
     * son statut. Horloge du téléphone décalée (409 avec l'heure du serveur) : l'écart est retenu et l'envoi repart.
     */
    static int post(Context context, JSONObject body, StringBuilder answer) throws Exception {
        byte[] bytes = body.toString().getBytes(StandardCharsets.UTF_8);
        for (int attempt = 0; ; attempt++) {
            StringBuilder got = new StringBuilder();
            int status = postOnce(context, bytes, got);
            if (status == 409 && attempt == 0 && adjustClock(context, got.toString())) {
                continue;
            }
            if (answer != null) {
                answer.append(got);
            }
            return status;
        }
    }

    private static int postOnce(Context context, byte[] bytes, StringBuilder answer) throws Exception {
        SharedPreferences prefs = prefs(context);
        String time = String.valueOf(System.currentTimeMillis() / 1000 + prefs.getLong("clock_offset", 0));
        String key = Device.publicKey();
        String signature = Device.sign(time, bytes);
        HttpURLConnection http = (HttpURLConnection) new URL(prefs.getString("url", "")).openConnection();
        try {
            http.setConnectTimeout(15_000);
            http.setReadTimeout(20_000);
            http.setRequestMethod("POST");
            http.setDoOutput(true);
            http.setRequestProperty("Authorization", "Bearer " + prefs.getString("token", ""));
            http.setRequestProperty("X-Passerelle-Time", time);
            http.setRequestProperty("X-Passerelle-Key", key);
            http.setRequestProperty("X-Passerelle-Signature", signature);
            http.setRequestProperty("Content-Type", "application/json; charset=utf-8");
            http.setRequestProperty("Accept", "application/json");
            try (OutputStream out = http.getOutputStream()) {
                out.write(bytes);
            }
            int status = http.getResponseCode();
            try (InputStream in = status < 400 ? http.getInputStream() : http.getErrorStream()) {
                if (in != null) {
                    java.io.ByteArrayOutputStream read = new java.io.ByteArrayOutputStream();
                    byte[] buffer = new byte[4096];
                    int count;
                    while ((count = in.read(buffer)) > 0 && read.size() < 200_000) {
                        read.write(buffer, 0, count);
                    }
                    answer.append(new String(read.toByteArray(), StandardCharsets.UTF_8));
                }
            } catch (Exception ignored) {
                // Réponse sans contenu lisible : le statut suffit
            }
            return status;
        } finally {
            http.disconnect();
        }
    }

    /** Le serveur donne son heure quand celle du téléphone est trop décalée pour que la signature soit acceptée */
    private static boolean adjustClock(Context context, String answer) {
        try {
            long server = new JSONObject(answer).optLong("server_time", 0);
            if (server <= 0) {
                return false;
            }
            prefs(context).edit().putLong("clock_offset", server - System.currentTimeMillis() / 1000).apply();
            return true;
        } catch (Exception e) {
            return false;
        }
    }

    /** Message écrit par le serveur dans un refus (« Code faux. Encore 3 essais. ») */
    static String message(String answer, String fallback) {
        try {
            String message = new JSONObject(answer).optString("message");
            return message.isEmpty() ? fallback : message;
        } catch (Exception e) {
            return fallback;
        }
    }

    /** Le serveur dit si le code de validation de ce téléphone est choisi (essai, signe de vie) */
    static void notePin(Context context, String answer) {
        try {
            JSONObject data = new JSONObject(answer).getJSONObject("data");
            if (data.has("pin_set")) {
                prefs(context).edit().putBoolean("pin_set", data.optBoolean("pin_set")).apply();
            }
        } catch (Exception ignored) {
        }
    }

    static boolean pinSet(Context context) {
        return prefs(context).getBoolean("pin_set", false);
    }

    /** Choisir ou changer le code de validation (4 à 8 chiffres) ; le changer demande l'ancien */
    static void setPin(Context context, final String pin, final String old, final Answer answer) {
        final Context app = context.getApplicationContext();
        WORKER.execute(() -> {
            try {
                JSONObject body = new JSONObject();
                body.put("set_pin", pin);
                if (old != null && !old.isEmpty()) {
                    body.put("old_pin", old);
                }
                StringBuilder got = new StringBuilder();
                int status = post(app, body, got);
                if (status == 200) {
                    prefs(app).edit().putBoolean("pin_set", true).apply();
                    journal(app, "Code de validation enregistré.");
                    answer.done(true, "Code de validation enregistré.");
                } else {
                    answer.done(false, message(got.toString(), status == 422 ? "Le code doit avoir 4 à 8 chiffres." : "Jibiat a répondu " + status + "."));
                }
            } catch (Exception e) {
                answer.done(false, "Serveur injoignable. Vérifiez le réseau, puis réessayez.");
            }
        });
    }

    /** Réponse du serveur à une action faite sur ce téléphone (décision, code de validation) */
    interface Answer {
        void done(boolean ok, String message);
    }

    static void decide(Context context, final String id, final boolean received, final String pin, final Answer answer) {
        final Context app = context.getApplicationContext();
        WORKER.execute(() -> {
            try {
                JSONObject body = new JSONObject();
                body.put("decide", id);
                body.put("decision", received ? "received" : "missing");
                body.put("pin", pin);
                StringBuilder got = new StringBuilder();
                int status = post(app, body, got);
                if (status == 200) {
                    journal(app, received ? "Paiement confirmé sur ce téléphone." : "Paiement déclaré non reçu sur ce téléphone.");
                    answer.done(true, received ? "Paiement confirmé." : "Paiement noté « non reçu ».");
                } else if (status == 404) {
                    answer.done(true, "Ce paiement n'attend plus de réponse.");
                } else {
                    if (status == 409) {
                        prefs(app).edit().putBoolean("pin_set", false).apply();
                    }
                    answer.done(false, message(got.toString(), "Jibiat a répondu " + status + ". Réessayez."));
                }
            } catch (Exception e) {
                answer.done(false, "Serveur injoignable. Vérifiez le réseau, puis réessayez.");
            }
        });
    }

    /**
     * Dernier paiement transmis, gardé pour la grande carte de l'écran principal, avec un son bref. Ce qui n'est pas
     * un paiement reçu n'est pas annoncé.
     */
    private static void announce(Context context, String answer, String text) {
        String outcome;
        try {
            outcome = new JSONObject(answer).getJSONObject("data").optString("outcome");
        } catch (Exception e) {
            return;
        }
        if (!outcome.equals("matched") && !outcome.equals("unmatched") && !outcome.equals("ambiguous")) {
            return;
        }
        prefs(context).edit().putString("last_outcome", outcome).putString("last_text", text).putLong("last_at", System.currentTimeMillis()).apply();
        try {
            android.media.RingtoneManager.getRingtone(context, android.media.RingtoneManager.getDefaultUri(android.media.RingtoneManager.TYPE_NOTIFICATION)).play();
        } catch (Exception ignored) {
        }
        final Runnable onChange = lastListener;
        if (onChange != null) {
            MAIN.post(onChange);
        }
    }

    private static volatile Runnable lastListener;

    static void listenLast(Runnable onChange) {
        lastListener = onChange;
    }

    private static String outcome(String answer) {
        try {
            switch (new JSONObject(answer).getJSONObject("data").optString("outcome")) {
                case "matched":
                    return "Paiement validé :";
                case "unmatched":
                    return "Transmis, aucun paiement annoncé :";
                case "ambiguous":
                    return "Transmis, au validateur de choisir :";
                default:
                    return "Transmis (pas un paiement reçu) :";
            }
        } catch (Exception e) {
            return "Transmis :";
        }
    }

    static String refusal(int status, String answer) {
        return message(answer, status == 401 ? "Code de liaison refusé : reliez de nouveau le téléphone depuis la console." : "Jibiat a répondu " + status + ".");
    }

    private static long retryDelay() {
        return RETRY_MS[Math.min(failures, RETRY_MS.length - 1)];
    }

    private static String nextRetry() {
        long ms = retryDelay();
        return ms >= 60_000 ? "une minute" : (ms / 1000) + " secondes";
    }

    /**
     * Paiement reçu (« … reçu: Nom (numéro) a payé 200F … ») : le seul texte de Wave que Jibiat utilise. Un montant en
     * francs avec « reçu » ou « payé » suffit : si Wave change sa phrase, le serveur la fait lire par l'IA (sans la
     * valider seule). Les autres notifications du compte (soldes, codes, publicités) restent sur le téléphone.
     */
    static boolean isPaymentReceived(String text) {
        String t = text.toLowerCase(java.util.Locale.ROOT).replace('\u00a0', ' ').replace('\u202f', ' ');
        boolean amount = java.util.regex.Pattern.compile("\\d[\\d .,]*\\s*f(cfa)?\\b").matcher(t).find();
        return amount && (t.contains("reçu") || t.contains("recu") || t.contains("payé") || t.contains("paye") || t.contains("paiement"));
    }

    private static synchronized void retryLater(final Context context) {
        if (retryPlanned) {
            return;
        }
        retryPlanned = true;
        long delay = retryDelay();
        failures++;
        MAIN.postDelayed(() -> {
            synchronized (Outbox.class) {
                retryPlanned = false;
            }
            flush(context);
        }, delay);
    }

    private static synchronized JSONObject first(Context context) {
        try {
            JSONArray queue = new JSONArray(prefs(context).getString(QUEUE, "[]"));
            return queue.length() == 0 ? null : queue.getJSONObject(0);
        } catch (Exception e) {
            prefs(context).edit().remove(QUEUE).apply();
            return null;
        }
    }

    private static synchronized void remove(Context context, JSONObject sent) {
        try {
            JSONArray queue = new JSONArray(prefs(context).getString(QUEUE, "[]"));
            JSONArray kept = new JSONArray();
            boolean removed = false;
            for (int i = 0; i < queue.length(); i++) {
                JSONObject item = queue.getJSONObject(i);
                if (!removed && item.toString().equals(sent.toString())) {
                    removed = true;
                } else {
                    kept.put(item);
                }
            }
            prefs(context).edit().putString(QUEUE, kept.toString()).apply();
        } catch (Exception e) {
            prefs(context).edit().remove(QUEUE).apply();
        }
    }

    static synchronized int waiting(Context context) {
        try {
            return new JSONArray(prefs(context).getString(QUEUE, "[]")).length();
        } catch (Exception e) {
            return 0;
        }
    }

    static synchronized void journal(Context context, String line) {
        try {
            JSONArray journal = new JSONArray(prefs(context).getString(JOURNAL, "[]"));
            String stamped = new SimpleDateFormat("dd/MM HH:mm", Locale.FRANCE).format(new Date()) + "  " + line;
            // Panne qui dure : la même ligne n'est pas répétée chaque minute
            if (journal.length() > 0 && journal.getString(journal.length() - 1).substring(13).equals(line)) {
                return;
            }
            journal.put(stamped);
            while (journal.length() > MAX_JOURNAL) {
                journal.remove(0);
            }
            prefs(context).edit().putString(JOURNAL, journal.toString()).apply();
        } catch (Exception ignored) {
        }
    }

    static synchronized String journalText(Context context) {
        try {
            JSONArray journal = new JSONArray(prefs(context).getString(JOURNAL, "[]"));
            StringBuilder text = new StringBuilder();
            for (int i = journal.length() - 1; i >= 0; i--) {
                text.append(journal.getString(i)).append("\n\n");
            }
            return text.toString();
        } catch (Exception e) {
            return "";
        }
    }

    private static String shorten(String text) {
        return text.length() > 90 ? text.substring(0, 90) + "…" : text;
    }

    private static String iso(long millis) {
        SimpleDateFormat format = new SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss'Z'", Locale.US);
        format.setTimeZone(TimeZone.getTimeZone("UTC"));
        return format.format(new Date(millis));
    }

    /** Nom du serveur d'une adresse, pour l'affichage */
    static final class Uri {
        static String host(String url) {
            try {
                return new URL(url).getHost();
            } catch (Exception e) {
                return url;
            }
        }
    }
}
