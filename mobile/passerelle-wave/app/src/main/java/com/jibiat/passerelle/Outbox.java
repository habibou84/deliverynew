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
        prefs(context).edit().putString("url", parts[0].trim()).putString("token", parts[1].trim()).apply();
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
                int status = post(app, body, null);
                journal(app, status == 200 ? "Essai réussi : Jibiat reconnaît ce téléphone." : refusal(status));
            } catch (Exception e) {
                journal(app, "Essai : serveur injoignable (" + e.getMessage() + ").");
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
                    journal(context, refusal(status));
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

    static int post(Context context, JSONObject body, StringBuilder answer) throws Exception {
        SharedPreferences prefs = prefs(context);
        HttpURLConnection http = (HttpURLConnection) new URL(prefs.getString("url", "")).openConnection();
        try {
            http.setConnectTimeout(15_000);
            http.setReadTimeout(20_000);
            http.setRequestMethod("POST");
            http.setDoOutput(true);
            http.setRequestProperty("Authorization", "Bearer " + prefs.getString("token", ""));
            http.setRequestProperty("Content-Type", "application/json; charset=utf-8");
            http.setRequestProperty("Accept", "application/json");
            try (OutputStream out = http.getOutputStream()) {
                out.write(body.toString().getBytes(StandardCharsets.UTF_8));
            }
            int status = http.getResponseCode();
            if (answer != null && status == 200) {
                try (InputStream in = http.getInputStream()) {
                    java.io.ByteArrayOutputStream bytes = new java.io.ByteArrayOutputStream();
                    byte[] buffer = new byte[4096];
                    int read;
                    while ((read = in.read(buffer)) > 0 && bytes.size() < 200_000) {
                        bytes.write(buffer, 0, read);
                    }
                    answer.append(new String(bytes.toByteArray(), StandardCharsets.UTF_8));
                }
            }
            return status;
        } finally {
            http.disconnect();
        }
    }

    /** Réponse donnée sur l'écran d'alarme : reçu ou non reçu */
    interface Answer {
        void done(boolean ok, String message);
    }

    static void decide(Context context, final String id, final boolean received, final Answer answer) {
        final Context app = context.getApplicationContext();
        WORKER.execute(() -> {
            try {
                JSONObject body = new JSONObject();
                body.put("decide", id);
                body.put("decision", received ? "received" : "missing");
                int status = post(app, body, null);
                if (status == 200) {
                    journal(app, received ? "Paiement confirmé sur ce téléphone." : "Paiement déclaré non reçu sur ce téléphone.");
                    answer.done(true, received ? "Paiement confirmé." : "Paiement noté « non reçu ».");
                } else if (status == 404) {
                    answer.done(true, "Ce paiement n'attend plus de réponse.");
                } else {
                    answer.done(false, "Jibiat a répondu " + status + ". Réessayez.");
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

    private static String refusal(int status) {
        if (status == 401) {
            return "Code de liaison refusé : reliez de nouveau le téléphone depuis la console.";
        }
        return "Jibiat a répondu " + status + ".";
    }

    private static long retryDelay() {
        return RETRY_MS[Math.min(failures, RETRY_MS.length - 1)];
    }

    private static String nextRetry() {
        long ms = retryDelay();
        return ms >= 60_000 ? "une minute" : (ms / 1000) + " secondes";
    }

    /**
     * Paiement reçu (« … reçu: Nom (numéro) a payé 200F … ») : le seul texte de Wave que Jibiat utilise. Les autres
     * notifications du compte (achats, transferts, soldes) restent sur le téléphone.
     */
    static boolean isPaymentReceived(String text) {
        String t = text.toLowerCase(java.util.Locale.ROOT);
        return (t.contains("reçu") || t.contains("recu")) && (t.contains("a payé") || t.contains("a paye"));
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
