package com.plv.grimwald.network;

import android.content.Context;

import com.google.gson.Gson;

import java.util.concurrent.TimeUnit;

import okhttp3.OkHttpClient;
import okhttp3.Request;
import okhttp3.ResponseBody;
import retrofit2.Response;
import retrofit2.Retrofit;
import retrofit2.converter.gson.GsonConverterFactory;

public class ApiClient {

    // Emulator reaching PC XAMPP: http://10.0.2.2/grimwald/api/
    // Real phone on same Wi-Fi:   http://<YOUR-PC-IPV4>/grimwald/api/  (e.g. http://192.168.1.5/grimwald/api/)
    public static final String BASE_URL = "http://10.0.2.2/grimwald/api/";

    private static ApiService apiService;

    public static ApiService getService(Context context) {
        if (apiService == null) {
            SessionManager session = new SessionManager(context.getApplicationContext());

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
                    .baseUrl(BASE_URL)
                    .client(client)
                    .addConverterFactory(GsonConverterFactory.create())
                    .build();

            apiService = retrofit.create(ApiService.class);
        }
        return apiService;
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