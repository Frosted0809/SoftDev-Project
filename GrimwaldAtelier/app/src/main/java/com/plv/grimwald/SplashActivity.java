package com.plv.grimwald;

import android.content.Intent;
import android.content.SharedPreferences;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;

import androidx.appcompat.app.AppCompatActivity;
import androidx.core.splashscreen.SplashScreen;

public class SplashActivity extends AppCompatActivity {

    private static final long SPLASH_DELAY_MS = 2000L;
    private final Handler handler = new Handler(Looper.getMainLooper());
    private Runnable navigateRunnable;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        // Install Android 12+ system splash screen before super.onCreate
        SplashScreen.installSplashScreen(this);
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_splash);

        navigateRunnable = () -> {
            SharedPreferences prefs = getSharedPreferences("grimwald_prefs", MODE_PRIVATE);
            String token = prefs.getString("auth_token", null);

            Class<?> destination = (token != null && !token.isEmpty())
                    ? MainActivity.class
                    : LoginActivity.class;

            startActivity(new Intent(SplashActivity.this, destination));
            finish();
        };

        handler.postDelayed(navigateRunnable, SPLASH_DELAY_MS);
    }

    @Override
    protected void onDestroy() {
        super.onDestroy();
        // Prevent opening a screen if the user closes the app during the 2-second splash
        if (navigateRunnable != null) {
            handler.removeCallbacks(navigateRunnable);
        }
    }
}