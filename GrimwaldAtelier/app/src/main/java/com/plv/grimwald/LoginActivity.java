package com.plv.grimwald;

import android.content.Intent;
import android.os.Bundle;
import android.text.InputType;
import android.view.View;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;

import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;

import com.google.android.material.textfield.TextInputEditText;
import com.plv.grimwald.network.ApiClient;
import com.plv.grimwald.network.Models;
import com.plv.grimwald.network.SessionManager;

import okhttp3.HttpUrl;
import retrofit2.Call;
import retrofit2.Callback;
import retrofit2.Response;

public class LoginActivity extends AppCompatActivity {

    private TextInputEditText etUsername, etPassword;
    private TextView tvError, tvServerUrl;
    private Button btnLogin;
    private ProgressBar pbLogin;
    private SessionManager session;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_login);

        session = new SessionManager(this);

        etUsername = findViewById(R.id.etUsername);
        etPassword = findViewById(R.id.etPassword);
        tvError = findViewById(R.id.tvLoginError);
        tvServerUrl = findViewById(R.id.tvServerUrl);
        btnLogin = findViewById(R.id.btnLogin);
        pbLogin = findViewById(R.id.pbLogin);

        refreshServerUrlLabel();
        tvServerUrl.setOnClickListener(v -> showServerUrlDialog());
        btnLogin.setOnClickListener(v -> attemptLogin());
    }

    private void refreshServerUrlLabel() {
        tvServerUrl.setText("Server: " + session.getBaseUrl() + " (Tap to configure)");
    }

    private void showServerUrlDialog() {
        int padH = Math.round(20 * getResources().getDisplayMetrics().density);
        int padV = Math.round(8 * getResources().getDisplayMetrics().density);

        LinearLayout container = new LinearLayout(this);
        container.setOrientation(LinearLayout.VERTICAL);
        container.setPadding(padH, padV, padH, padV);

        TextView tvHint = new TextView(this);
        tvHint.setText("USB cable: http://127.0.0.1/grimwald/api/ | Wi-Fi: http://<PC-IP>/grimwald/api/");
        tvHint.setTextSize(12f);
        tvHint.setPadding(0, 0, 0, padV);

        EditText etUrl = new EditText(this);
        etUrl.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_URI);
        etUrl.setSingleLine(true);
        etUrl.setHint(SessionManager.DEFAULT_BASE_URL);
        etUrl.setText(session.getBaseUrl());
        etUrl.setSelection(etUrl.getText().length());

        container.addView(tvHint);
        container.addView(etUrl);

        new AlertDialog.Builder(this)
                .setTitle("Configure Server URL")
                .setView(container)
                .setPositiveButton("Save", (dialog, which) -> {
                    String raw = etUrl.getText().toString();
                    String normalized = SessionManager.normalizeBaseUrl(raw);
                    if (HttpUrl.parse(normalized) == null) {
                        Toast.makeText(this, "Invalid server URL. Please check format.", Toast.LENGTH_LONG).show();
                        return;
                    }
                    session.setBaseUrl(normalized);
                    ApiClient.resetClient();
                    refreshServerUrlLabel();
                    Toast.makeText(this, "Server URL saved.", Toast.LENGTH_SHORT).show();
                })
                .setNeutralButton("Reset USB", (dialog, which) -> {
                    session.setBaseUrl(SessionManager.DEFAULT_BASE_URL);
                    ApiClient.resetClient();
                    refreshServerUrlLabel();
                    Toast.makeText(this, "Reset to USB default.", Toast.LENGTH_SHORT).show();
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    private void attemptLogin() {
        String user = etUsername.getText() != null ? etUsername.getText().toString().trim() : "";
        String pass = etPassword.getText() != null ? etPassword.getText().toString() : "";

        if (user.isEmpty() || pass.isEmpty()) {
            showError("Username and password are required.");
            return;
        }

        tvError.setVisibility(View.GONE);
        setLoading(true);

        ApiClient.getService(this).login(new Models.LoginRequest(user, pass))
                .enqueue(new Callback<Models.ApiResponse<Models.LoginData>>() {
                    @Override
                    public void onResponse(Call<Models.ApiResponse<Models.LoginData>> call,
                                           Response<Models.ApiResponse<Models.LoginData>> resp) {
                        setLoading(false);
                        if (resp.isSuccessful() && resp.body() != null && resp.body().success) {
                            Models.LoginData data = resp.body().data;
                            session.saveSession(data.token, data.user);
                            startActivity(new Intent(LoginActivity.this, MainActivity.class));
                            finish();
                        } else {
                            showError(ApiClient.parseError(resp));
                        }
                    }

                    @Override
                    public void onFailure(Call<Models.ApiResponse<Models.LoginData>> call, Throwable t) {
                        setLoading(false);
                        showError("Cannot reach server (" + session.getBaseUrl() + "). Check USB/Wi-Fi and XAMPP.\n" + t.getMessage());
                    }
                });
    }

    private void showError(String msg) {
        tvError.setText(msg);
        tvError.setVisibility(View.VISIBLE);
    }

    private void setLoading(boolean loading) {
        btnLogin.setEnabled(!loading);
        pbLogin.setVisibility(loading ? View.VISIBLE : View.GONE);
    }
}
