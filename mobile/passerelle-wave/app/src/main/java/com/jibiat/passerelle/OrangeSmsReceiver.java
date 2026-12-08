package com.jibiat.passerelle;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.provider.Telephony;
import android.telephony.SmsMessage;

import java.util.Locale;

/**
 * Lit les SMS d'Orange Money (« Transfert de 10100.00F recu de KONAN 0711662613. Ref :PP… ») et les confie à l'envoi
 * vers Jibiat. Seuls les SMS dont l'expéditeur porte le nom d'Orange Money sont transmis : un SMS envoyé depuis un
 * numéro de téléphone, même avec le même texte, est ignoré. Les autres SMS ne sont ni gardés ni transmis.
 */
public class OrangeSmsReceiver extends BroadcastReceiver {

    @Override
    public void onReceive(Context context, Intent intent) {
        if (!Telephony.Sms.Intents.SMS_RECEIVED_ACTION.equals(intent.getAction())) {
            return;
        }
        SmsMessage[] parts = Telephony.Sms.Intents.getMessagesFromIntent(intent);
        if (parts == null || parts.length == 0 || parts[0] == null) {
            return;
        }
        String sender = parts[0].getDisplayOriginatingAddress();
        if (!fromOrangeMoney(sender)) {
            return;
        }
        // Un long SMS arrive en plusieurs morceaux
        StringBuilder text = new StringBuilder();
        for (SmsMessage part : parts) {
            if (part != null && part.getMessageBody() != null) {
                text.append(part.getMessageBody());
            }
        }
        if (text.length() == 0) {
            return;
        }
        long at = parts[0].getTimestampMillis();
        Outbox.add(context, "sms:" + at + ":" + text.toString().hashCode(), sender, text.toString(), System.currentTimeMillis());
        Outbox.flush(context);
    }

    /** Nom d'expéditeur d'Orange Money (« OrangeMoney », « OMCI »…), jamais un numéro de téléphone */
    static boolean fromOrangeMoney(String sender) {
        if (sender == null) {
            return false;
        }
        String name = sender.toLowerCase(Locale.ROOT);
        return (name.contains("orange") || name.contains("omci")) && !name.matches(".*\\d{6,}.*");
    }
}
