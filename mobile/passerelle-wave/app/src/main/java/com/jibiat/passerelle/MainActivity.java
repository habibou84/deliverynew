package com.jibiat.passerelle;

import android.Manifest;
import android.content.pm.PackageManager;
import android.app.Activity;
import android.content.Context;
import android.content.Intent;
import android.content.res.ColorStateList;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.graphics.drawable.RippleDrawable;
import android.os.Build;
import android.os.Bundle;
import android.os.PowerManager;
import android.provider.Settings;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

/**
 * Écran principal du téléphone des paiements : état de la passerelle, dernier paiement reçu en grand, paiements qui
 * attendent une décision, étapes de mise en route (accès aux notifications, code de liaison, batterie, essai, SMS
 * d'Orange Money en option, sonnerie, code de validation) et journal de ce qui a été transmis. L'écran reste allumé.
 */
public class MainActivity extends Activity {

    private static final int INK = 0xFF0F172A;      // ardoise foncée (titres, bouton principal)
    private static final int MUTED = 0xFF64748B;    // texte secondaire
    private static final int PAGE = 0xFFF1F5F9;     // fond de page
    private static final int LINE = 0xFFE2E8F0;     // bordures
    private static final int GREEN = 0xFF047857;
    private static final int GREEN_SOFT = 0xFFD1FAE5;
    private static final int AMBER = 0xFFB45309;
    private static final int AMBER_SOFT = 0xFFFEF3C7;

    private TextView stateBadge;
    private TextView stateDetail;
    private TextView[] marks = new TextView[7];
    private LinearLayout lastCard;
    private TextView lastTitle;
    private TextView lastText;
    private Button pending;
    private TextView linkedTo;
    private TextView journal;
    private EditText code;
    private TextView waveApp;
    private EditText oldPin;
    private EditText newPin;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);

        LinearLayout root = column();
        root.setBackgroundColor(INK);
        root.setFitsSystemWindows(true);
        root.addView(header());

        // Téléphone dédié : l'écran reste allumé
        getWindow().addFlags(android.view.WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);

        LinearLayout page = column();
        page.setPadding(dp(16), dp(16), dp(16), dp(24));

        // Paiements qui attendent une décision : ouvre l'écran d'alarme
        pending = button("", v -> startActivity(new Intent(this, AlarmActivity.class)), 0xFFB91C1C, 0, 0xFFFFFFFF);
        pending.setTextSize(18);
        pending.setMinHeight(dp(64));
        pending.setMinimumHeight(dp(64));
        LinearLayout.LayoutParams pendingParams = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        pendingParams.bottomMargin = dp(12);
        pending.setLayoutParams(pendingParams);
        page.addView(pending);

        // Dernier paiement reçu, en grand
        lastCard = card();
        lastTitle = label("", 22, 0xFFFFFFFF, true);
        lastCard.addView(lastTitle);
        lastText = label("", 16, 0xFFFFFFFF, false);
        lastText.setLayoutParams(spaced(8));
        lastCard.addView(lastText);
        page.addView(lastCard);

        // 1. Accès aux notifications
        LinearLayout access = step(0, "Autoriser l'accès aux notifications",
                "Pour lire la notification « Paiement réussi » de Wave Business. Les autres applications ne sont pas lues.");
        access.addView(secondary("Ouvrir les réglages", v -> open(new Intent(Settings.ACTION_NOTIFICATION_LISTENER_SETTINGS))));
        waveApp = note("");
        access.addView(waveApp);
        access.addView(note("Android refuse (« paramètre restreint ») ? Paramètres › Applications › Passerelle Wave › menu ⋮ › Autoriser les paramètres restreints."));
        page.addView(access);

        // 2. Code de liaison
        LinearLayout link = step(1, "Coller le code de liaison",
                "Console Jibiat › Paiements Wave › Validation automatique › « Relier le téléphone ».");
        linkedTo = note("");
        linkedTo.setTextColor(GREEN);
        link.addView(linkedTo);
        code = new EditText(this);
        code.setHint("https://…#…");
        code.setHintTextColor(0xFF94A3B8);
        code.setTextColor(INK);
        code.setTextSize(13);
        code.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_VISIBLE_PASSWORD | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
        code.setBackground(shape(0xFFFFFFFF, LINE, 10));
        code.setPadding(dp(12), dp(10), dp(12), dp(10));
        code.setLayoutParams(spaced(10));
        link.addView(code);
        link.addView(primary("Enregistrer le code", v -> saveCode()));
        page.addView(link);

        // 3. Batterie
        LinearLayout battery = step(2, "Laisser l'application active",
                "Choisissez « Toutes les applications », puis Passerelle Wave : « Ne pas optimiser ». Sinon Android peut l'endormir.");
        battery.addView(secondary("Réglages de la batterie", v -> open(new Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS))));
        page.addView(battery);

        // 4. Essai
        LinearLayout test = step(3, "Essayer la liaison", "Jibiat doit reconnaître ce téléphone : le résultat s'affiche dans le journal.");
        test.addView(primary("Essayer maintenant", v -> {
            if (!Outbox.linked(this)) {
                toast("Collez d'abord le code de liaison.");
                return;
            }
            toast("Essai en cours…");
            Outbox.test(this, this::refresh);
        }));
        page.addView(test);

        // 5. Orange Money (facultatif)
        LinearLayout orange = step(4, "Orange Money : autoriser les SMS (facultatif)",
                "Pour lire le SMS « Transfert de … recu de … » d'Orange Money. Seuls les SMS d'Orange Money sont transmis ; vos autres SMS ne sont pas lus.");
        orange.addView(secondary("Autoriser les SMS", v -> requestPermissions(new String[] {Manifest.permission.RECEIVE_SMS}, 1)));
        orange.addView(note("Android refuse ? Même réglage qu'à l'étape 1 : « Autoriser les paramètres restreints », puis recommencer."));
        page.addView(orange);

        // 6. Sonnerie
        LinearLayout ring = step(5, "Sonnerie des paiements à valider",
                "Un paiement déclaré payé attend une décision : ce téléphone sonne comme un réveil, même en silencieux, et affiche l'alarme jusqu'à votre réponse.");
        ring.addView(secondary("Autoriser les notifications", v -> {
            if (Build.VERSION.SDK_INT >= 33) {
                requestPermissions(new String[] {"android.permission.POST_NOTIFICATIONS"}, 2);
            } else {
                toast("Déjà autorisé sur cette version d'Android.");
            }
        }));
        if (Build.VERSION.SDK_INT >= 34) {
            ring.addView(secondary("Autoriser l'affichage plein écran", v -> open(new Intent("android.settings.MANAGE_APP_USE_FULL_SCREEN_INTENT", android.net.Uri.parse("package:" + getPackageName())))));
        }
        ring.addView(primary("Essayer la sonnerie (10 secondes)", v -> {
            if (!Outbox.linked(this)) {
                toast("Collez d'abord le code de liaison.");
                return;
            }
            Watch.start(this);
            Watch.test(this);
        }));
        page.addView(ring);

        // 7. Code de validation
        LinearLayout pin = step(6, "Code de validation",
                "Choisissez un code de 4 à 8 chiffres. Il est demandé avant chaque réponse « Reçu » ou « Non reçu » donnée sur ce téléphone : sans lui, personne ne valide un paiement, même le téléphone en main.");
        oldPin = pinField("Code actuel");
        pin.addView(oldPin);
        newPin = pinField("Nouveau code (4 à 8 chiffres)");
        pin.addView(newPin);
        pin.addView(primary("Enregistrer le code de validation", v -> savePin()));
        pin.addView(note("Code oublié : reliez de nouveau le téléphone depuis la console (nouveau code de liaison), puis choisissez un nouveau code."));
        page.addView(pin);

        // Journal
        LinearLayout log = card();
        log.addView(label("Journal", 16, INK, true));
        journal = label("", 13, 0xFF334155, false);
        journal.setTextIsSelectable(true);
        journal.setLineSpacing(dp(2), 1f);
        journal.setLayoutParams(spaced(8));
        log.addView(journal);
        page.addView(log);

        ScrollView scroll = new ScrollView(this);
        scroll.setBackgroundColor(PAGE);
        scroll.setFillViewport(true);
        scroll.addView(page);
        root.addView(scroll, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1f));
        setContentView(root);
    }

    @Override
    public void onRequestPermissionsResult(int requestCode, String[] permissions, int[] results) {
        super.onRequestPermissionsResult(requestCode, permissions, results);
        refresh();
    }

    @Override
    protected void onResume() {
        super.onResume();
        Outbox.flush(this);
        Watch.start(this);
        Watch.listen(() -> runOnUiThread(this::refresh));
        Outbox.listenLast(this::refresh);
        refresh();
    }

    @Override
    protected void onPause() {
        Watch.listen(null);
        Outbox.listenLast(null);
        super.onPause();
    }

    private void saveCode() {
        if (!Outbox.saveCode(this, code.getText().toString())) {
            toast("Code incomplet : copiez-le en entier depuis la console (il commence par https://).");
            return;
        }
        code.setText("");
        toast("Code enregistré.");
        Outbox.test(this, this::refresh);
        Watch.start(this);
        refresh();
    }

    private void savePin() {
        if (!Outbox.linked(this)) {
            toast("Collez d'abord le code de liaison.");
            return;
        }
        String chosen = newPin.getText().toString().trim();
        if (!chosen.matches("\\d{4,8}")) {
            toast("Le code doit avoir 4 à 8 chiffres.");
            return;
        }
        Outbox.setPin(this, chosen, oldPin.getText().toString().trim(), (ok, message) -> runOnUiThread(() -> {
            toast(message);
            if (ok) {
                oldPin.setText("");
                newPin.setText("");
            }
            refresh();
        }));
    }

    private EditText pinField(String hint) {
        EditText field = new EditText(this);
        field.setHint(hint);
        field.setHintTextColor(0xFF94A3B8);
        field.setTextColor(INK);
        field.setTextSize(16);
        field.setInputType(InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_VARIATION_PASSWORD);
        field.setBackground(shape(0xFFFFFFFF, LINE, 10));
        field.setPadding(dp(12), dp(10), dp(12), dp(10));
        field.setLayoutParams(spaced(10));
        return field;
    }

    private void refresh() {
        boolean access = listening();
        boolean linked = Outbox.linked(this);
        boolean awake = unrestricted();
        int waiting = Outbox.waiting(this);
        String lines = Outbox.journalText(this);
        boolean tested = lines.contains("Essai réussi") || lines.contains("Paiement validé") || lines.contains("Transmis");

        boolean ready = access && linked;
        stateBadge.setText(ready ? "En service" : "À terminer");
        stateBadge.setTextColor(ready ? GREEN : AMBER);
        stateBadge.setBackground(shape(ready ? GREEN_SOFT : AMBER_SOFT, 0, 99));
        stateDetail.setText(!access ? "Autorisez l'accès aux notifications (étape 1)."
                : !linked ? "Collez le code de liaison (étape 2)."
                : waiting > 0 ? waiting + " notification(s) en attente d'envoi."
                : "Les paiements annoncés se valident seuls. " + (Watch.lastBeatAt() > 0
                        ? "Jibiat a des nouvelles de ce téléphone (" + new java.text.SimpleDateFormat("HH:mm", java.util.Locale.FRANCE).format(new java.util.Date(Watch.lastBeatAt())) + ")."
                        : "Premier signe de vie en cours…"));

        int waitingAlarms = Watch.waiting().length();
        pending.setVisibility(waitingAlarms > 0 ? View.VISIBLE : View.GONE);
        pending.setText(waitingAlarms > 1 ? "⏰ " + waitingAlarms + " paiements à valider" : "⏰ Un paiement à valider");

        android.content.SharedPreferences prefs = Outbox.prefs(this);
        long lastAt = prefs.getLong("last_at", 0);
        lastCard.setVisibility(lastAt > 0 ? View.VISIBLE : View.GONE);
        if (lastAt > 0) {
            String outcome = prefs.getString("last_outcome", "");
            boolean matched = "matched".equals(outcome);
            lastCard.setBackground(shape(matched ? GREEN : AMBER, 0, 16));
            lastTitle.setText((matched ? "✓ Paiement validé" : "ambiguous".equals(outcome) ? "Paiement reçu : à attribuer" : "Paiement reçu, non attendu")
                    + " · " + new java.text.SimpleDateFormat("dd/MM HH:mm", java.util.Locale.FRANCE).format(new java.util.Date(lastAt)));
            lastText.setText(prefs.getString("last_text", ""));
        }

        mark(0, access);
        mark(1, linked);
        mark(2, awake);
        mark(3, linked && tested);
        mark(4, checkSelfPermission(Manifest.permission.RECEIVE_SMS) == PackageManager.PERMISSION_GRANTED);
        android.app.NotificationManager notifications = (android.app.NotificationManager) getSystemService(Context.NOTIFICATION_SERVICE);
        mark(5, notifications != null && notifications.areNotificationsEnabled()
                && (Build.VERSION.SDK_INT < 34 || notifications.canUseFullScreenIntent()));

        boolean pinSet = Outbox.pinSet(this);
        mark(6, linked && pinSet);
        oldPin.setVisibility(pinSet ? View.VISIBLE : View.GONE);
        String wave = WaveSource.installed(this);
        waveApp.setText(wave != null ? "✓ Application Wave trouvée sur ce téléphone (" + wave + ") : seules ses notifications sont lues."
                : "Wave Business n'est pas installée sur ce téléphone : installez-la depuis Google Play. Seules ses notifications sont lues.");
        waveApp.setTextColor(wave != null ? GREEN : AMBER);

        linkedTo.setVisibility(linked ? View.VISIBLE : View.GONE);
        linkedTo.setText(linked ? "✓ Relié à " + Outbox.server(this) + ". Un nouveau code remplace l'ancien." : "");
        journal.setText(lines.isEmpty() ? "Rien pour l'instant." : lines.trim());
    }

    private boolean listening() {
        return Watch.listening(this);
    }

    private boolean unrestricted() {
        PowerManager power = (PowerManager) getSystemService(Context.POWER_SERVICE);
        return power != null && power.isIgnoringBatteryOptimizations(getPackageName());
    }

    private void open(Intent intent) {
        try {
            startActivity(intent);
        } catch (Exception e) {
            startActivity(new Intent(Settings.ACTION_SETTINGS));
        }
    }

    // ----- Mise en page -----

    private View header() {
        LinearLayout header = column();
        header.setPadding(dp(20), dp(20), dp(20), dp(20));

        LinearLayout top = new LinearLayout(this);
        top.setOrientation(LinearLayout.HORIZONTAL);
        top.setGravity(Gravity.CENTER_VERTICAL);
        TextView title = label("Passerelle Wave", 22, 0xFFFFFFFF, true);
        top.addView(title, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f));
        stateBadge = label("", 12, AMBER, true);
        stateBadge.setPadding(dp(10), dp(4), dp(10), dp(4));
        top.addView(stateBadge);
        header.addView(top);

        TextView by = label("Jibiat · validation automatique des paiements Wave", 13, 0xFF94A3B8, false);
        by.setLayoutParams(spaced(2));
        header.addView(by);

        stateDetail = label("", 14, 0xFFE2E8F0, false);
        stateDetail.setLayoutParams(spaced(12));
        header.addView(stateDetail);
        return header;
    }

    /** Carte d'une étape : pastille (numéro, puis ✓), titre et explication ; les boutons s'ajoutent dessous */
    private LinearLayout step(int index, String title, String help) {
        LinearLayout card = card();

        LinearLayout head = new LinearLayout(this);
        head.setOrientation(LinearLayout.HORIZONTAL);
        head.setGravity(Gravity.CENTER_VERTICAL);
        TextView mark = label(String.valueOf(index + 1), 13, MUTED, true);
        mark.setGravity(Gravity.CENTER);
        head.addView(mark, new LinearLayout.LayoutParams(dp(28), dp(28)));
        marks[index] = mark;
        TextView name = label(title, 16, INK, true);
        LinearLayout.LayoutParams nameParams = new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f);
        nameParams.leftMargin = dp(10);
        head.addView(name, nameParams);
        card.addView(head);

        TextView text = label(help, 14, MUTED, false);
        text.setLayoutParams(spaced(8));
        card.addView(text);
        return card;
    }

    private void mark(int index, boolean done) {
        TextView mark = marks[index];
        mark.setText(done ? "✓" : String.valueOf(index + 1));
        mark.setTextColor(done ? 0xFFFFFFFF : MUTED);
        mark.setBackground(shape(done ? GREEN : PAGE, done ? 0 : LINE, 99));
    }

    private LinearLayout card() {
        LinearLayout card = column();
        card.setBackground(shape(0xFFFFFFFF, LINE, 16));
        card.setPadding(dp(16), dp(16), dp(16), dp(16));
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        params.bottomMargin = dp(12);
        card.setLayoutParams(params);
        return card;
    }

    private LinearLayout column() {
        LinearLayout column = new LinearLayout(this);
        column.setOrientation(LinearLayout.VERTICAL);
        return column;
    }

    private TextView label(String value, int size, int color, boolean bold) {
        TextView view = new TextView(this);
        view.setText(value);
        view.setTextSize(size);
        view.setTextColor(color);
        if (bold) {
            view.setTypeface(Typeface.DEFAULT_BOLD);
        }
        return view;
    }

    private TextView note(String value) {
        TextView view = label(value, 12, MUTED, false);
        view.setLayoutParams(spaced(8));
        return view;
    }

    private Button primary(String text, View.OnClickListener action) {
        return button(text, action, INK, 0, 0xFFFFFFFF);
    }

    private Button secondary(String text, View.OnClickListener action) {
        return button(text, action, 0xFFFFFFFF, 0xFFCBD5E1, INK);
    }

    private Button button(String text, View.OnClickListener action, int fill, int stroke, int textColor) {
        Button button = new Button(this);
        button.setText(text);
        button.setAllCaps(false);
        button.setTextSize(15);
        button.setTextColor(textColor);
        button.setTypeface(Typeface.DEFAULT_BOLD);
        button.setStateListAnimator(null);
        button.setBackground(new RippleDrawable(ColorStateList.valueOf(0x33808080), shape(fill, stroke, 12), null));
        button.setMinHeight(dp(46));
        button.setMinimumHeight(dp(46));
        button.setOnClickListener(action);
        button.setLayoutParams(spaced(12));
        return button;
    }

    private GradientDrawable shape(int fill, int stroke, int radius) {
        GradientDrawable shape = new GradientDrawable();
        shape.setColor(fill);
        shape.setCornerRadius(dp(radius));
        if (stroke != 0) {
            shape.setStroke(dp(1), stroke);
        }
        return shape;
    }

    private LinearLayout.LayoutParams spaced(int top) {
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        params.topMargin = dp(top);
        return params;
    }

    private int dp(int value) {
        return Math.round(value * getResources().getDisplayMetrics().density);
    }

    private void toast(String message) {
        Toast.makeText(this, message, Toast.LENGTH_LONG).show();
    }
}
