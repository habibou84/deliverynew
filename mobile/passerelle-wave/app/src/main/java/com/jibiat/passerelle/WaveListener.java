package com.jibiat.passerelle;

import android.app.Notification;
import android.os.Bundle;
import android.service.notification.NotificationListenerService;
import android.service.notification.StatusBarNotification;


/**
 * Lit les notifications de Wave Business (« Paiement réussi! … a payé 200F … ») et les confie à l'envoi vers Jibiat.
 * Les notifications des autres applications ne sont ni lues ni transmises.
 */
public class WaveListener extends NotificationListenerService {

    @Override
    public void onListenerConnected() {
        // Reprise des envois restés en attente (téléphone redémarré, réseau revenu)
        Outbox.flush(this);
        Watch.start(this);
    }

    @Override
    public void onNotificationPosted(StatusBarNotification sbn) {
        // Seulement la vraie application Wave (nom exact, signature retenue la première fois)
        if (!WaveSource.trusted(this, sbn.getPackageName())) {
            return;
        }
        Notification notification = sbn.getNotification();
        // Le résumé d'un groupe (« 3 nouveaux messages ») répète les autres notifications
        if (notification == null || (notification.flags & Notification.FLAG_GROUP_SUMMARY) != 0) {
            return;
        }
        Bundle extras = notification.extras;
        if (extras == null) {
            return;
        }
        CharSequence title = extras.getCharSequence(Notification.EXTRA_TITLE);
        CharSequence text = extras.getCharSequence(Notification.EXTRA_BIG_TEXT);
        if (text == null || text.length() == 0) {
            text = extras.getCharSequence(Notification.EXTRA_TEXT);
        }
        if (text == null || text.length() == 0) {
            return;
        }
        // Seuls les paiements reçus partent chez Jibiat
        if (!Outbox.isPaymentReceived(text.toString())) {
            return;
        }
        Outbox.add(this, sbn.getKey(), title == null ? "" : title.toString(), text.toString(), sbn.getPostTime());
        Outbox.flush(this);
    }
}
