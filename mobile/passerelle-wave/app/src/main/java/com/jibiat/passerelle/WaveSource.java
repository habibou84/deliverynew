package com.jibiat.passerelle;

import android.content.Context;
import android.content.SharedPreferences;
import android.content.pm.PackageInfo;
import android.content.pm.PackageManager;
import android.content.pm.Signature;
import android.os.Build;

import java.security.MessageDigest;

/**
 * D'où vient une notification : seules celles de la vraie application Wave sont lues. Le nom de l'application doit
 * être exactement celui de Wave (une application dont le nom contient seulement « wave » est ignorée), et sa
 * signature, retenue la première fois, ne doit plus changer : une fausse application Wave installée à la place de la
 * vraie n'est pas écoutée.
 */
final class WaveSource {

    /** Wave Business (compte marchand) et Wave (compte personnel) */
    static final String[] PACKAGES = {"com.wave.business", "com.wave.personal"};

    private WaveSource() {
    }

    /** La notification vient-elle de la vraie application Wave ? */
    static boolean trusted(Context context, String app) {
        if (!known(app)) {
            return false;
        }
        String signature = signature(context, app);
        if (signature == null) {
            Outbox.journal(context, "Notification ignorée : la signature de " + app + " est illisible.");
            return false;
        }
        SharedPreferences prefs = Outbox.prefs(context);
        String pinned = prefs.getString("wave_cert_" + app, null);
        if (pinned == null) {
            prefs.edit().putString("wave_cert_" + app, signature).apply();
            return true;
        }
        if (!pinned.equals(signature)) {
            Outbox.journal(context, "Notification REFUSÉE : l'application " + app + " n'est plus celle du premier jour. Vérifiez ce téléphone, puis collez un nouveau code de liaison.");
            return false;
        }
        return true;
    }

    /** L'application Wave installée sur ce téléphone, pour l'écran de mise en route (null : aucune) */
    static String installed(Context context) {
        for (String app : PACKAGES) {
            if (signature(context, app) != null) {
                return app;
            }
        }
        return null;
    }

    /** Nouveau code de liaison : les signatures retenues repartent de zéro */
    static void forget(Context context) {
        SharedPreferences.Editor editor = Outbox.prefs(context).edit();
        for (String app : PACKAGES) {
            editor.remove("wave_cert_" + app);
        }
        editor.apply();
    }

    private static boolean known(String app) {
        for (String known : PACKAGES) {
            if (known.equals(app)) {
                return true;
            }
        }
        return false;
    }

    /** Empreinte SHA-256 du certificat qui signe l'application (null : pas installée) */
    @SuppressWarnings("deprecation")
    private static String signature(Context context, String app) {
        try {
            PackageManager manager = context.getPackageManager();
            Signature[] signatures;
            if (Build.VERSION.SDK_INT >= 28) {
                PackageInfo info = manager.getPackageInfo(app, PackageManager.GET_SIGNING_CERTIFICATES);
                signatures = info.signingInfo == null ? null : info.signingInfo.getApkContentsSigners();
            } else {
                signatures = manager.getPackageInfo(app, PackageManager.GET_SIGNATURES).signatures;
            }
            if (signatures == null || signatures.length == 0) {
                return null;
            }
            byte[] digest = MessageDigest.getInstance("SHA-256").digest(signatures[0].toByteArray());
            StringBuilder hex = new StringBuilder();
            for (byte b : digest) {
                hex.append(String.format("%02x", b));
            }
            return hex.toString();
        } catch (Exception e) {
            return null;
        }
    }
}
