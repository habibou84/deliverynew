package com.jibiat.livreur.calls;

import android.Manifest;
import android.database.Cursor;
import android.provider.CallLog;

import com.getcapacitor.JSArray;
import com.getcapacitor.JSObject;
import com.getcapacitor.PermissionState;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.getcapacitor.annotation.Permission;

import org.json.JSONException;

import java.util.ArrayList;
import java.util.List;

/**
 * Module « Calls » : preuve d'appel. Relit le journal d'appels du téléphone pour les seuls numéros demandés (ceux de
 * la course ouverte) : heure, durée, sens. Les autres appels du livreur ne quittent jamais le téléphone.
 */
@CapacitorPlugin(
    name = "Calls",
    permissions = { @Permission(strings = { Manifest.permission.READ_CALL_LOG }, alias = "callLog") }
)
public class CallsPlugin extends Plugin {

    private static final int TAIL = 8;
    private static final int MAX_ROWS = 300;

    @PluginMethod
    public void status(PluginCall call) {
        JSObject result = new JSObject();
        result.put("granted", getPermissionState("callLog") == PermissionState.GRANTED);
        call.resolve(result);
    }

    /** Appels depuis « since » (millisecondes) vers ou depuis les numéros « numbers » */
    @PluginMethod
    public void recent(PluginCall call) {
        JSArray found = new JSArray();
        JSObject result = new JSObject();
        result.put("calls", found);
        if (getPermissionState("callLog") != PermissionState.GRANTED) {
            call.resolve(result);
            return;
        }

        List<String> tails = new ArrayList<>();
        JSArray numbers = call.getArray("numbers", new JSArray());
        try {
            for (Object number : numbers.toList()) {
                String tail = tail(String.valueOf(number));
                if (tail != null) tails.add(tail);
            }
        } catch (JSONException e) {
            call.resolve(result);
            return;
        }
        Long since = call.getLong("since", System.currentTimeMillis() - 12L * 3600 * 1000);
        if (tails.isEmpty()) {
            call.resolve(result);
            return;
        }

        String[] columns = { CallLog.Calls.NUMBER, CallLog.Calls.TYPE, CallLog.Calls.DATE, CallLog.Calls.DURATION };
        try (Cursor cursor = getContext().getContentResolver().query(
                CallLog.Calls.CONTENT_URI, columns, CallLog.Calls.DATE + " >= ?",
                new String[] { String.valueOf(since) }, CallLog.Calls.DATE + " DESC")) {
            int rows = 0;
            while (cursor != null && cursor.moveToNext() && rows++ < MAX_ROWS) {
                String number = cursor.getString(0);
                String tail = tail(number);
                if (tail == null || !tails.contains(tail)) continue;
                int type = cursor.getInt(1);
                JSObject entry = new JSObject();
                entry.put("number", number);
                entry.put("direction", type == CallLog.Calls.OUTGOING_TYPE ? "outgoing" : (type == CallLog.Calls.INCOMING_TYPE ? "incoming" : "missed"));
                entry.put("date", cursor.getLong(2));
                entry.put("duration", cursor.getLong(3));
                found.put(entry);
            }
        } catch (SecurityException e) {
            // Autorisation retirée entre-temps : aucun appel
        }
        call.resolve(result);
    }

    /** Huit derniers chiffres : le même numéro, avec ou sans indicatif */
    private static String tail(String number) {
        if (number == null) return null;
        String digits = number.replaceAll("\\D", "");
        return digits.length() < TAIL ? null : digits.substring(digits.length() - TAIL);
    }
}
