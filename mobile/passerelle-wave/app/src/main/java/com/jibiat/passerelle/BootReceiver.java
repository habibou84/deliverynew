package com.jibiat.passerelle;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;

/**
 * Téléphone rallumé ou application mise à jour : le service permanent repart sans attendre qu'on ouvre l'application.
 */
public class BootReceiver extends BroadcastReceiver {

    @Override
    public void onReceive(Context context, Intent intent) {
        String action = intent.getAction();
        if (Intent.ACTION_BOOT_COMPLETED.equals(action) || Intent.ACTION_MY_PACKAGE_REPLACED.equals(action)) {
            Watch.start(context);
            Outbox.flush(context);
        }
    }
}
