package com.jibiat.passerelle;

import android.Manifest;
import android.content.pm.PackageManager;
import android.app.Activity;
import android.content.ComponentName;
import android.content.Context;
import android.content.Intent;
import android.content.res.ColorStateList;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.graphics.drawable.RippleDrawable;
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
 * Écran unique : état de la passerelle, étapes de mise en route (accès aux notifications, code de liaison de
 * la console Jibiat, batterie, essai, SMS d'Orange Money en option) et journal de ce qui a été transmis.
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
    private TextView[] marks = new TextView[5];
    private TextView linkedTo;
    private TextView journal;
    private EditText code;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);

        LinearLayout root = column();
        root.setBackgroundColor(INK);
        root.setFitsSystemWindows(true);
        root.addView(header());

        LinearLayout page = column();
        page.setPadding(dp(16), dp(16), dp(16), dp(24));

        // 1. Accès aux notifications
        LinearLayout access = step(0, "Autoriser l'accès aux notifications",
                "Pour lire la notification « Paiement réussi » de Wave Business. Les autres applications ne sont pas lues.");
        access.addView(secondary("Ouvrir les réglages", v -> open(new Intent(Settings.ACTION_NOTIFICATION_LISTENER_SETTINGS))));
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
        refresh();
    }

    private void saveCode() {
        if (!Outbox.saveCode(this, code.getText().toString())) {
            toast("Code incomplet : copiez-le en entier depuis la console (il commence par https://).");
            return;
        }
        code.setText("");
        toast("Code enregistré.");
        Outbox.test(this, this::refresh);
        refresh();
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
                : "Les paiements Wave annoncés se valident seuls.");

        mark(0, access);
        mark(1, linked);
        mark(2, awake);
        mark(3, linked && tested);
        mark(4, checkSelfPermission(Manifest.permission.RECEIVE_SMS) == PackageManager.PERMISSION_GRANTED);

        linkedTo.setVisibility(linked ? View.VISIBLE : View.GONE);
        linkedTo.setText(linked ? "✓ Relié à " + Outbox.server(this) + ". Un nouveau code remplace l'ancien." : "");
        journal.setText(lines.isEmpty() ? "Rien pour l'instant." : lines.trim());
    }

    private boolean listening() {
        String enabled = Settings.Secure.getString(getContentResolver(), "enabled_notification_listeners");
        return enabled != null && enabled.contains(new ComponentName(this, WaveListener.class).flattenToString());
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
