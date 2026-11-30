package com.plv.grimwald;

import android.content.Intent;
import android.os.Bundle;
import android.view.View;
import android.widget.Button;
import android.widget.ProgressBar;
import android.widget.TextView;

import androidx.appcompat.app.AppCompatActivity;

import com.google.android.material.textfield.TextInputEditText;
import com.plv.grimwald.network.ApiClient;
import com.plv.grimwald.network.Models;
import com.plv.grimwald.network.SessionManager;

import retrofit2.Call;
import retrofit2.Callback;
import retrofit2.Response;

public class LoginActivity extends AppCompatActivity {

    private TextInputEditText etUsername, etPassword;
    private TextView tvError;
    private Button btnLogin;
    private ProgressBar pbLogin;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_login);

        etUsername = findViewById(R.id.etUsername);
        etPassword = findViewById(R.id.etPassword);
        tvError = findViewById(R.id.tvLoginError);
        btnLogin = findViewById(R.id.btnLogin);
        pbLogin = findViewById(R.id.pbLogin);

        btnLogin.setOnClickListener(v -> attemptLogin());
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
                            new SessionManager(LoginActivity.this).saveSession(data.token, data.user);
                            startActivity(new Intent(LoginActivity.this, MainActivity.class));
                            finish();
                        } else {
                            showError(ApiClient.parseError(resp));
                        }
                    }

                    @Override
                    public void onFailure(Call<Models.ApiResponse<Models.LoginData>> call, Throwable t) {
                        setLoading(false);
                        showError("Cannot reach server. Check Wi-Fi and XAMPP.\n" + t.getMessage());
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