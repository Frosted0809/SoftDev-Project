package com.plv.grimwald.network;

import android.content.Context;
import android.content.SharedPreferences;

import java.util.Locale;

public class SessionManager {
    private static final String PREF_NAME = "grimwald_prefs";
    private static final String KEY_BASE_URL = "base_url";

    // Default for physical phone over USB Type-C with `adb reverse tcp:80 tcp:80`
    public static final String DEFAULT_BASE_URL = "http://127.0.0.1/grimwald/api/";

    private final SharedPreferences prefs;

    public SessionManager(Context context) {
        prefs = context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE);
    }

    public void saveSession(String token, Models.User user) {
        prefs.edit()
                .putString("auth_token", token)
                .putString("user_name", user.full_name)
                .putString("user_username", user.username)
                .putString("user_role", user.role)
                .apply();
    }

    public String getToken() { return prefs.getString("auth_token", null); }
    public String getFullName() { return prefs.getString("user_name", "Staff"); }
    public String getUsername() { return prefs.getString("user_username", ""); }
    public String getRole() { return prefs.getString("user_role", "staff"); }

    public String getBaseUrl() {
        return normalizeBaseUrl(prefs.getString(KEY_BASE_URL, DEFAULT_BASE_URL));
    }

    public void setBaseUrl(String url) {
        prefs.edit()
                .putString(KEY_BASE_URL, normalizeBaseUrl(url))
                .apply();
    }

    public static String normalizeBaseUrl(String url) {
        if (url == null) {
            return DEFAULT_BASE_URL;
        }
        String normalized = url.trim();
        if (normalized.isEmpty()) {
            return DEFAULT_BASE_URL;
        }
        String lower = normalized.toLowerCase(Locale.US);
        if (!lower.startsWith("http://") && !lower.startsWith("https://")) {
            normalized = "http://" + normalized;
        }
        if (!normalized.endsWith("/")) {
            normalized = normalized + "/";
        }
        return normalized;
    }

    /**
     * Clears only auth/session fields so the configured Server URL persists across logouts.
     */
    public void clear() {
        prefs.edit()
                .remove("auth_token")
                .remove("user_name")
                .remove("user_username")
                .remove("user_role")
                .apply();
    }
}
