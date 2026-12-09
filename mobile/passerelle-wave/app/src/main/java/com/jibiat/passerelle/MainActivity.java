package com.jibiat.passerelle;

import android.app.Activity;
import android.content.ComponentName;
import android.content.Intent;
import android.graphics.Typeface;
import android.os.Bundle;
import android.provider.Settings;
import android.text.InputType;
import android.view.View;
import android.view.ViewGroup;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

/**
 * Écran unique : coller le code de liaison de la console Jibiat, autoriser la lecture des notifications,
 * essayer la liaison et suivre ce qui a été transmis.
 */
public class MainActivity extends Activity {

    private TextView status;
    private TextView journal;
    private EditText code;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        int pad = (int) (16 * getResources().getDisplayMetrics().density);

        LinearLayout page = new LinearLayout(this);
        page.setOrientation(LinearLayout.VERTICAL);
        page.setPadding(pad, pad, pad, pad);
        page.setFitsSystemWindows(true);

        page.addView(text("Passerelle Wave", 22, true));
        page.addView(text("Transmet à Jibiat les notifications « Paiement réussi » de Wave Business : les paiements annoncés se valident seuls. "
                + "Les notifications des autres applications ne sont pas lues.", 14, false));

        status = text("", 15, false);
        status.setPadding(0, pad, 0, pad / 2);
        page.addView(status);

        page.addView(button("1. Autoriser l'accès aux notifications", v -> open(new Intent(Settings.ACTION_NOTIFICATION_LISTENER_SETTINGS))));
        page.addView(text("Si Android refuse (« paramètre restreint ») : Paramètres › Applications › Passerelle Wave › menu ⋮ › Autoriser les paramètres restreints.", 12, false));

        page.addView(text("2. Code de liaison (console Jibiat › Paiements Wave › Validation automatique)", 14, true));
        code = new EditText(this);
        code.setHint("https://…#…");
        code.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_VISIBLE_PASSWORD | InputType.TYPE_TEXT_FLAG_MULTI_LINE);
        code.setTextSize(13);
        page.addView(code);
        page.addView(button("Enregistrer le code", v -> saveCode()));

        page.addView(button("3. Laisser l'application active (batterie)", v -> open(new Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS))));
        page.addView(text("Choisissez « Toutes les applications », puis Passerelle Wave : « Ne pas optimiser ». Sinon Android peut l'endormir.", 12, false));

        page.addView(button("4. Essayer la liaison", v -> {
            if (!Outbox.linked(this)) {
                toast("Collez d'abord le code de liaison.");
                return;
            }
            toast("Essai en cours…");
            Outbox.test(this, this::refresh);
        }));

        page.addView(text("Journal", 16, true));
        journal = text("", 13, false);
        journal.setTextIsSelectable(true);
        page.addView(journal);

        ScrollView scroll = new ScrollView(this);
        scroll.addView(page);
        setContentView(scroll);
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
        int waiting = Outbox.waiting(this);
        status.setText((access ? "✓ Accès aux notifications autorisé" : "✗ Accès aux notifications à autoriser (étape 1)")
                + "\n" + (linked ? "✓ Relié à " + Outbox.server(this) : "✗ Code de liaison à coller (étape 2)")
                + (waiting > 0 ? "\n" + waiting + " notification(s) en attente d'envoi" : ""));
        String lines = Outbox.journalText(this);
        journal.setText(lines.isEmpty() ? "Rien pour l'instant." : lines);
    }

    private boolean listening() {
        String enabled = Settings.Secure.getString(getContentResolver(), "enabled_notification_listeners");
        return enabled != null && enabled.contains(new ComponentName(this, WaveListener.class).flattenToString());
    }

    private void open(Intent intent) {
        try {
            startActivity(intent);
        } catch (Exception e) {
            startActivity(new Intent(Settings.ACTION_SETTINGS));
        }
    }

    private TextView text(String value, int size, boolean bold) {
        TextView view = new TextView(this);
        view.setText(value);
        view.setTextSize(size);
        view.setTextColor(0xFF0F172A);
        if (bold) {
            view.setTypeface(Typeface.DEFAULT_BOLD);
        }
        view.setPadding(0, 12, 0, 12);
        return view;
    }

    private Button button(String label, View.OnClickListener action) {
        Button button = new Button(this);
        button.setText(label);
        button.setAllCaps(false);
        button.setOnClickListener(action);
        button.setLayoutParams(new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        return button;
    }

    private void toast(String message) {
        Toast.makeText(this, message, Toast.LENGTH_LONG).show();
    }
}
