package com.plv.grimwald;

import android.app.DatePickerDialog;
import android.content.Intent;
import android.os.Bundle;
import android.view.View;
import android.widget.Button;
import android.widget.EditText;
import android.widget.TextView;
import android.widget.Toast;

import androidx.appcompat.app.AppCompatActivity;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import com.google.android.material.bottomnavigation.BottomNavigationView;
import com.plv.grimwald.network.ApiClient;
import com.plv.grimwald.network.Models;
import com.plv.grimwald.network.SessionManager;

import java.util.Calendar;
import java.util.List;
import java.util.Locale;

import retrofit2.Call;
import retrofit2.Callback;
import retrofit2.Response;

public class MainActivity extends AppCompatActivity {

    private SessionManager session;
    private View tabHome, tabHistory, tabChat, tabAccount;
    private TextView tvTopTitle, tvHomeEmpty, tvHistoryEmpty;
    private RentalAdapter todayAdapter, historyAdapter;
    private EditText etHistorySearch;
    private Button btnFilterDate;
    private String selectedFilterDate = "";

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_main);

        session = new SessionManager(this);
        if (session.getToken() == null) {
            goToLogin();
            return;
        }

        tvTopTitle = findViewById(R.id.tvTopTitle);
        tabHome = findViewById(R.id.tabHome);
        tabHistory = findViewById(R.id.tabHistory);
        tabChat = findViewById(R.id.tabChat);
        tabAccount = findViewById(R.id.tabAccount);

        // Home
        ((TextView) findViewById(R.id.tvGreeting)).setText("Welcome, " + session.getFullName());
        tvHomeEmpty = findViewById(R.id.tvHomeEmpty);
        findViewById(R.id.btnNewRental).setOnClickListener(v ->
                startActivity(new Intent(this, NewRentalActivity.class)));

        RecyclerView rvToday = findViewById(R.id.rvTodayRentals);
        rvToday.setLayoutManager(new LinearLayoutManager(this));
        todayAdapter = new RentalAdapter(this::openDetail);
        rvToday.setAdapter(todayAdapter);

        // History
        etHistorySearch = findViewById(R.id.etHistorySearch);
        btnFilterDate = findViewById(R.id.btnFilterDate);
        tvHistoryEmpty = findViewById(R.id.tvHistoryEmpty);

        RecyclerView rvHistory = findViewById(R.id.rvHistoryRentals);
        rvHistory.setLayoutManager(new LinearLayoutManager(this));
        historyAdapter = new RentalAdapter(this::openDetail);
        rvHistory.setAdapter(historyAdapter);

        btnFilterDate.setOnClickListener(v -> pickFilterDate());
        findViewById(R.id.btnHistorySearch).setOnClickListener(v -> loadHistory());

        // Account
        ((TextView) findViewById(R.id.tvAccountName)).setText(session.getFullName());
        ((TextView) findViewById(R.id.tvAccountMeta)).setText(session.getUsername() + " • " + session.getRole());
        findViewById(R.id.btnLogout).setOnClickListener(v -> performLogout());

        // Bottom Nav
        BottomNavigationView nav = findViewById(R.id.bottomNav);
        nav.setOnItemSelectedListener(item -> {
            int id = item.getItemId();
            tabHome.setVisibility(id == R.id.nav_home ? View.VISIBLE : View.GONE);
            tabHistory.setVisibility(id == R.id.nav_history ? View.VISIBLE : View.GONE);
            tabChat.setVisibility(id == R.id.nav_chat ? View.VISIBLE : View.GONE);
            tabAccount.setVisibility(id == R.id.nav_account ? View.VISIBLE : View.GONE);

            if (id == R.id.nav_home) {
                tvTopTitle.setText("Grimwald Atelier");
                loadTodayRentals();
            } else if (id == R.id.nav_history) {
                tvTopTitle.setText("Rental History");
                loadHistory();
            } else if (id == R.id.nav_chat) {
                tvTopTitle.setText("Assistant");
            } else if (id == R.id.nav_account) {
                tvTopTitle.setText("Account");
            }
            return true;
        });
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (tabHome.getVisibility() == View.VISIBLE) loadTodayRentals();
        if (tabHistory.getVisibility() == View.VISIBLE) loadHistory();
    }

    private void loadTodayRentals() {
        ApiClient.getService(this).listRentals(1, null, null, null)
                .enqueue(new Callback<Models.ApiResponse<List<Models.RentalSummary>>>() {
                    @Override
                    public void onResponse(Call<Models.ApiResponse<List<Models.RentalSummary>>> call,
                                           Response<Models.ApiResponse<List<Models.RentalSummary>>> resp) {
                        if (resp.code() == 401 || resp.code() == 403) {
                            session.clear();
                            goToLogin();
                            return;
                        }
                        if (resp.isSuccessful() && resp.body() != null && resp.body().success) {
                            List<Models.RentalSummary> items = resp.body().data;
                            todayAdapter.setItems(items);
                            tvHomeEmpty.setVisibility(items == null || items.isEmpty() ? View.VISIBLE : View.GONE);
                        }
                    }

                    @Override
                    public void onFailure(Call<Models.ApiResponse<List<Models.RentalSummary>>> call, Throwable t) {
                        Toast.makeText(MainActivity.this, "Network error loading today's rentals.", Toast.LENGTH_SHORT).show();
                    }
                });
    }

    private void loadHistory() {
        String q = etHistorySearch.getText().toString().trim();
        String d = selectedFilterDate.isEmpty() ? null : selectedFilterDate;

        ApiClient.getService(this).listRentals(null, q.isEmpty() ? null : q, d, d)
                .enqueue(new Callback<Models.ApiResponse<List<Models.RentalSummary>>>() {
                    @Override
                    public void onResponse(Call<Models.ApiResponse<List<Models.RentalSummary>>> call,
                                           Response<Models.ApiResponse<List<Models.RentalSummary>>> resp) {
                        if (resp.isSuccessful() && resp.body() != null && resp.body().success) {
                            List<Models.RentalSummary> items = resp.body().data;
                            historyAdapter.setItems(items);
                            tvHistoryEmpty.setVisibility(items == null || items.isEmpty() ? View.VISIBLE : View.GONE);
                        }
                    }

                    @Override
                    public void onFailure(Call<Models.ApiResponse<List<Models.RentalSummary>>> call, Throwable t) {
                        Toast.makeText(MainActivity.this, "Network error loading history.", Toast.LENGTH_SHORT).show();
                    }
                });
    }

    private void pickFilterDate() {
        if (!selectedFilterDate.isEmpty()) {
            selectedFilterDate = "";
            btnFilterDate.setText("Date: All");
            loadHistory();
            return;
        }
        Calendar c = Calendar.getInstance();
        new DatePickerDialog(this, (view, y, m, d) -> {
            selectedFilterDate = String.format(Locale.US, "%04d-%02d-%02d", y, m + 1, d);
            btnFilterDate.setText("Date: " + selectedFilterDate + " (tap to clear)");
            loadHistory();
        }, c.get(Calendar.YEAR), c.get(Calendar.MONTH), c.get(Calendar.DAY_OF_MONTH)).show();
    }

    private void openDetail(Models.RentalSummary r) {
        Intent i = new Intent(this, RentalDetailActivity.class);
        i.putExtra("rental_id", r.id);
        startActivity(i);
    }

    private void performLogout() {
        ApiClient.getService(this).logout().enqueue(new Callback<Models.ApiResponse<Object>>() {
            @Override public void onResponse(Call<Models.ApiResponse<Object>> c, Response<Models.ApiResponse<Object>> r) {
                session.clear();
                goToLogin();
            }
            @Override public void onFailure(Call<Models.ApiResponse<Object>> c, Throwable t) {
                session.clear();
                goToLogin();
            }
        });
    }

    private void goToLogin() {
        startActivity(new Intent(this, LoginActivity.class));
        finish();
    }
}