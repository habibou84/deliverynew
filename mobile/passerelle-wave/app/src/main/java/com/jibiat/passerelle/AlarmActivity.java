package com.jibiat.passerelle;

import android.app.Activity;
import android.app.AlertDialog;
import android.app.KeyguardManager;
import android.content.Context;
import android.content.Intent;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.view.WindowManager;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.TextView;
import android.widget.Toast;

import org.json.JSONArray;
import org.json.JSONObject;

import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.Locale;
import java.util.TimeZone;

/**
 * Écran d'alarme : un paiement attend une décision. Affiché en plein écran, par-dessus l'écran verrouillé, pendant
 * que le téléphone sonne. Trois réponses : Reçu, Non reçu (à confirmer), Je m'en occupe (silence de cinq minutes).
 * Reçu et Non reçu demandent le code de validation choisi à la mise en route, vérifié par le serveur.
 */
public class AlarmActivity extends Activity {

    private static final int RED = 0xFFB91C1C;
    private static final int RED_DARK = 0xFF7F1D1D;

    private final Handler main = new Handler(Looper.getMainLooper());
    private TextView title;
    private TextView amount;
    private TextView line;
    private TextView since;
    private TextView others;
    private Button received;
    private Button missing;
    private Button later;
    private String current = "";
    private boolean confirmMissing = false;
    private boolean busy = false;

    private final Runnable clock = new Runnable() {
        @Override
        public void run() {
            show();
            main.postDelayed(this, 15_000);
        }
    };

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        if (Build.VERSION.SDK_INT >= 27) {
            setShowWhenLocked(true);
            setTurnScreenOn(true);
            KeyguardManager keyguard = (KeyguardManager) getSystemService(Context.KEYGUARD_SERVICE);
            if (keyguard != null) {
                keyguard.requestDismissKeyguard(this, null);
            }
        } else {
            getWindow().addFlags(WindowManager.LayoutParams.FLAG_SHOW_WHEN_LOCKED | WindowManager.LayoutParams.FLAG_TURN_SCREEN_ON
                    | WindowManager.LayoutParams.FLAG_DISMISS_KEYGUARD);
        }
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);

        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setGravity(Gravity.CENTER_HORIZONTAL);
        root.setBackgroundColor(RED);
        root.setFitsSystemWindows(true);
        root.setPadding(dp(24), dp(32), dp(24), dp(24));

        title = text(22, true);
        root.addView(title);
        amount = text(56, true);
        amount.setPadding(0, dp(18), 0, dp(10));
        root.addView(amount);
        line = text(18, false);
        root.addView(line);
        since = text(16, false);
        since.setPadding(0, dp(10), 0, 0);
        since.setAlpha(0.85f);
        root.addView(since);
        others = text(15, true);
        others.setPadding(0, dp(10), 0, 0);
        root.addView(others);

        View space = new View(this);
        root.addView(space, new LinearLayout.LayoutParams(1, 0, 1f));

        TextView hint = text(15, false);
        hint.setText("Vérifiez sur ce téléphone que l'argent est arrivé, puis répondez.");
        hint.setAlpha(0.9f);
        root.addView(hint);

        received = button("✓  REÇU", 0xFFFFFFFF, 0xFF047857, v -> decide(true));
        root.addView(received);
        missing = button("✗  Non reçu", RED_DARK, 0xFFFFFFFF, v -> decide(false));
        root.addView(missing);
        later = button("Je m'en occupe (silence 5 min)", 0x33FFFFFF, 0xFFFFFFFF, v -> snooze());
        root.addView(later);

        setContentView(root);
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        show();
    }

    @Override
    protected void onResume() {
        super.onResume();
        Watch.listen(() -> main.post(this::show));
        main.post(clock);
    }

    @Override
    protected void onPause() {
        main.removeCallbacks(clock);
        Watch.listen(null);
        super.onPause();
    }

    /** Premier paiement qui sonne ; plus aucun : l'écran se ferme */
    private void show() {
        JSONArray due = Watch.ringing(this);
        JSONObject alarm = due.optJSONObject(0);
        if (alarm == null) {
            finish();
            return;
        }
        if (!alarm.optString("id").equals(current)) {
            current = alarm.optString("id");
            confirmMissing = false;
            missing.setText("✗  Non reçu");
        }
        title.setText(alarm.optString("title", "Paiement à valider"));
        amount.setText(alarm.optString("amount"));
        line.setText(alarm.optString("line"));
        long minutes = minutesSince(alarm.optString("since"));
        since.setText(minutes < 0 ? "" : minutes < 1 ? "Attend depuis moins d'une minute" : "Attend depuis " + minutes + " min");
        others.setText(due.length() > 1 ? "+ " + (due.length() - 1) + " autre(s) paiement(s) ensuite" : "");
    }

    private void decide(final boolean isReceived) {
        if (busy || current.isEmpty()) {
            return;
        }
        // « Non reçu » se confirme : un appui de trop ne refuse pas un paiement
        if (!isReceived && !confirmMissing) {
            confirmMissing = true;
            missing.setText("Confirmer : NON REÇU");
            return;
        }
        // Avoir le téléphone en main ne suffit pas : le code choisi à la mise en route est demandé
        if (!Outbox.pinSet(this)) {
            Toast.makeText(this, "Choisissez d'abord le code de validation (étape 7 de l'application).", Toast.LENGTH_LONG).show();
            startActivity(new Intent(this, MainActivity.class));
            return;
        }
        final EditText field = new EditText(this);
        field.setInputType(InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_VARIATION_PASSWORD);
        field.setHint("Code de validation");
        field.setGravity(Gravity.CENTER);
        field.setTextSize(24);
        AlertDialog dialog = new AlertDialog.Builder(this)
                .setTitle(isReceived ? "Confirmer : REÇU" : "Confirmer : NON REÇU")
                .setMessage(amount.getText() + "\n" + line.getText())
                .setView(field)
                .setPositiveButton("Valider", (d, which) -> send(isReceived, field.getText().toString().trim()))
                .setNegativeButton("Annuler", null)
                .create();
        if (dialog.getWindow() != null) {
            dialog.getWindow().setSoftInputMode(WindowManager.LayoutParams.SOFT_INPUT_STATE_ALWAYS_VISIBLE);
        }
        dialog.show();
        field.requestFocus();
    }

    private void send(final boolean isReceived, String pin) {
        if (busy || current.isEmpty()) {
            return;
        }
        if (pin.isEmpty()) {
            Toast.makeText(this, "Tapez le code de validation.", Toast.LENGTH_LONG).show();
            return;
        }
        busy = true;
        enable(false);
        final String id = current;
        Outbox.decide(this, id, isReceived, pin, (ok, message) -> main.post(() -> {
            busy = false;
            enable(true);
            Toast.makeText(this, message, Toast.LENGTH_LONG).show();
            if (ok) {
                Watch.forget(this, id);
                show();
            }
        }));
    }

    private void snooze() {
        if (current.isEmpty()) {
            return;
        }
        Watch.snooze(this, current);
        Toast.makeText(this, "Silence pendant 5 minutes. Le paiement attend toujours votre réponse.", Toast.LENGTH_LONG).show();
        show();
    }

    private void enable(boolean on) {
        received.setEnabled(on);
        missing.setEnabled(on);
        later.setEnabled(on);
    }

    private static long minutesSince(String iso) {
        try {
            SimpleDateFormat format = new SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ssXXX", Locale.US);
            format.setTimeZone(TimeZone.getTimeZone("UTC"));
            Date at = format.parse(iso);
            return at == null ? -1 : Math.max(0, (System.currentTimeMillis() - at.getTime()) / 60_000);
        } catch (Exception e) {
            return -1;
        }
    }

    private TextView text(int size, boolean bold) {
        TextView view = new TextView(this);
        view.setTextSize(size);
        view.setTextColor(0xFFFFFFFF);
        view.setGravity(Gravity.CENTER);
        if (bold) {
            view.setTypeface(Typeface.DEFAULT_BOLD);
        }
        return view;
    }

    private Button button(String label, int fill, int color, View.OnClickListener action) {
        Button button = new Button(this);
        button.setText(label);
        button.setAllCaps(false);
        button.setTextSize(20);
        button.setTextColor(color);
        button.setTypeface(Typeface.DEFAULT_BOLD);
        button.setStateListAnimator(null);
        GradientDrawable shape = new GradientDrawable();
        shape.setColor(fill);
        shape.setCornerRadius(dp(16));
        button.setBackground(shape);
        button.setMinHeight(dp(64));
        button.setMinimumHeight(dp(64));
        button.setOnClickListener(action);
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        params.topMargin = dp(14);
        button.setLayoutParams(params);
        return button;
    }

    private int dp(int value) {
        return Math.round(value * getResources().getDisplayMetrics().density);
    }
}
