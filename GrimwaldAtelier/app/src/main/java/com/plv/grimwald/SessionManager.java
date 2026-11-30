package com.plv.grimwald.network;

import android.content.Context;
import android.content.SharedPreferences;

public class SessionManager {
    private static final String PREF_NAME = "grimwald_prefs";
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

    public void clear() {
        prefs.edit().clear().apply();
    }
}