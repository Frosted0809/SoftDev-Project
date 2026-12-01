package com.plv.grimwald.network;

import android.content.Context;

import com.google.gson.Gson;

import java.util.concurrent.TimeUnit;

import okhttp3.HttpUrl;
import okhttp3.OkHttpClient;
import okhttp3.Request;
import okhttp3.ResponseBody;
import retrofit2.Response;
import retrofit2.Retrofit;
import retrofit2.converter.gson.GsonConverterFactory;

public class ApiClient {

    // USB Type-C (`adb reverse tcp:80 tcp:80`): http://127.0.0.1/grimwald/api/
    // Wi-Fi LAN (same network as PC XAMPP):     http://<PC-IPv4>/grimwald/api/
    // Android Emulator reaching PC XAMPP:       http://10.0.2.2/grimwald/api/
    public static final String BASE_URL = SessionManager.DEFAULT_BASE_URL;

    private static ApiService apiService;

    public static ApiService getService(Context context) {
        if (apiService == null) {
            SessionManager session = new SessionManager(context.getApplicationContext());
            String baseUrl = session.getBaseUrl();
            if (HttpUrl.parse(baseUrl) == null) {
                baseUrl = SessionManager.DEFAULT_BASE_URL;
            }

            OkHttpClient client = new OkHttpClient.Builder()
                    .connectTimeout(15, TimeUnit.SECONDS)
                    .readTimeout(20, TimeUnit.SECONDS)
                    .addInterceptor(chain -> {
                        Request original = chain.request();
                        Request.Builder builder = original.newBuilder()
                                .header("Accept", "application/json");
                        String token = session.getToken();
                        if (token != null && !token.isEmpty()) {
                            builder.header("Authorization", "Bearer " + token);
                        }
                        return chain.proceed(builder.build());
                    })
                    .build();

            Retrofit retrofit = new Retrofit.Builder()
                    .baseUrl(baseUrl)
                    .client(client)
                    .addConverterFactory(GsonConverterFactory.create())
                    .build();

            apiService = retrofit.create(ApiService.class);
        }
        return apiService;
    }

    /** Clears the cached Retrofit instance so a new Server URL takes effect immediately. */
    public static void resetClient() {
        apiService = null;
    }

    /** Extract the exact "message" field returned by PHP on HTTP 400/401/403/409 errors. */
    public static String parseError(Response<?> response) {
        try {
            ResponseBody err = response.errorBody();
            if (err != null) {
                Models.ApiResponse<?> parsed = new Gson().fromJson(err.string(), Models.ApiResponse.class);
                if (parsed != null && parsed.message != null && !parsed.message.isEmpty()) {
                    return parsed.message;
                }
            }
        } catch (Exception ignored) { }
        return "Request failed (HTTP " + response.code() + ").";
    }
}
