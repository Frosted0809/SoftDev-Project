package com.plv.grimwald;

import android.app.DatePickerDialog;
import android.content.Intent;
import android.graphics.Color;
import android.graphics.drawable.GradientDrawable;
import android.os.Bundle;
import android.util.TypedValue;
import android.view.Gravity;
import android.view.View;
import android.view.inputmethod.EditorInfo;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

import androidx.appcompat.app.AppCompatActivity;
import androidx.core.content.ContextCompat;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.core.view.WindowInsetsControllerCompat;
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

    // Assistant chat views
    private ScrollView svChatMessages;
    private LinearLayout llChatMessages;
    private TextView tvChatTyping;
    private EditText etChatInput;
    private Button btnSendChat, btnQuickOverdue, btnQuickStock, btnQuickPolicy;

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

        // Assistant Chat
        svChatMessages = findViewById(R.id.svChatMessages);
        llChatMessages = findViewById(R.id.llChatMessages);
        tvChatTyping = findViewById(R.id.tvChatTyping);
        etChatInput = findViewById(R.id.etChatInput);
        btnSendChat = findViewById(R.id.btnSendChat);
        btnQuickOverdue = findViewById(R.id.btnQuickOverdue);
        btnQuickStock = findViewById(R.id.btnQuickStock);
        btnQuickPolicy = findViewById(R.id.btnQuickPolicy);

        appendAssistantBubble(
                "Hello! Ask me about overdue rentals, available costumes/curios, daily rates, or rental policies.",
                null
        );

        btnSendChat.setOnClickListener(v -> sendChatQuestion(etChatInput.getText().toString()));
        etChatInput.setOnEditorActionListener((v, actionId, event) -> {
            if (actionId == EditorInfo.IME_ACTION_SEND) {
                sendChatQuestion(etChatInput.getText().toString());
                return true;
            }
            return false;
        });
        btnQuickOverdue.setOnClickListener(v -> sendChatQuestion("Which rentals are currently overdue?"));
        btnQuickStock.setOnClickListener(v -> sendChatQuestion("Which costumes or curios are low in stock?"));
        btnQuickPolicy.setOnClickListener(v -> sendChatQuestion("What is the late fee policy?"));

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
                scrollChatToBottom();
            } else if (id == R.id.nav_account) {
                tvTopTitle.setText("Account");
            }
            return true;
        });

        // Android 15 (targetSdk 35) edge-to-edge insets: keep top bar below status bar
        // and prevent gesture nav bar / soft keyboard from overlapping bottom controls
        WindowInsetsControllerCompat insetsController =
                WindowCompat.getInsetsController(getWindow(), getWindow().getDecorView());
        if (insetsController != null) {
            insetsController.setAppearanceLightStatusBars(false);
        }

        View mainRoot = findViewById(R.id.mainRoot);
        View topAppBar = findViewById(R.id.topAppBar);
        final int baseTopPadding = topAppBar.getPaddingTop();
        final int baseBottomPadding = nav.getPaddingBottom();

        ViewCompat.setOnApplyWindowInsetsListener(mainRoot, (v, insets) -> {
            Insets systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
            Insets ime = insets.getInsets(WindowInsetsCompat.Type.ime());

            // Extend dark emerald header smoothly behind status bar while pushing title below it
            topAppBar.setPadding(
                    topAppBar.getPaddingLeft(),
                    baseTopPadding + systemBars.top,
                    topAppBar.getPaddingRight(),
                    topAppBar.getPaddingBottom()
            );

            // Hide bottom nav and lift content above IME when keyboard is open;
            // otherwise restore bottom nav with gesture bar clearance
            if (ime.bottom > 0) {
                nav.setVisibility(View.GONE);
                v.setPadding(systemBars.left, 0, systemBars.right, ime.bottom);
                if (tabChat.getVisibility() == View.VISIBLE) {
                    scrollChatToBottom();
                }
            } else {
                nav.setVisibility(View.VISIBLE);
                v.setPadding(systemBars.left, 0, systemBars.right, 0);
                nav.setPadding(
                        nav.getPaddingLeft(),
                        nav.getPaddingTop(),
                        nav.getPaddingRight(),
                        baseBottomPadding + systemBars.bottom
                );
            }
            return insets;
        });
        ViewCompat.requestApplyInsets(mainRoot);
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

    // ---------- Phase 7: Grimwald Assistant Chat ----------

    private void sendChatQuestion(String rawQuestion) {
        if (!btnSendChat.isEnabled()) {
            return;
        }
        String question = rawQuestion == null ? "" : rawQuestion.trim();
        if (question.isEmpty()) {
            Toast.makeText(this, "Please type a question first.", Toast.LENGTH_SHORT).show();
            return;
        }

        appendUserBubble(question);
        etChatInput.setText("");
        setChatSending(true);
        scrollChatToBottom();

        ApiClient.getService(this).askAssistant(new Models.ChatRequest(question))
                .enqueue(new Callback<Models.ApiResponse<Models.ChatResponse>>() {
                    @Override
                    public void onResponse(Call<Models.ApiResponse<Models.ChatResponse>> call,
                                           Response<Models.ApiResponse<Models.ChatResponse>> resp) {
                        if (isFinishing() || isDestroyed()) {
                            return;
                        }
                        setChatSending(false);

                        if (resp.code() == 401 || resp.code() == 403) {
                            session.clear();
                            goToLogin();
                            return;
                        }

                        Models.ApiResponse<Models.ChatResponse> body = resp.body();
                        if (resp.isSuccessful() && body != null && body.success && body.data != null) {
                            String answer = body.data.answer != null && !body.data.answer.trim().isEmpty()
                                    ? body.data.answer.trim()
                                    : "No answer returned.";
                            String caption = "gemini".equalsIgnoreCase(body.data.source)
                                    ? "Gemini AI"
                                    : "SQL Fallback";
                            appendAssistantBubble(answer, caption);
                        } else {
                            String errMsg = (resp.isSuccessful() && body != null
                                    && body.message != null && !body.message.isEmpty())
                                    ? body.message
                                    : ApiClient.parseError(resp);
                            appendErrorBubble(errMsg);
                        }
                    }

                    @Override
                    public void onFailure(Call<Models.ApiResponse<Models.ChatResponse>> call, Throwable t) {
                        if (isFinishing() || isDestroyed()) {
                            return;
                        }
                        setChatSending(false);
                        appendErrorBubble("Unable to reach Grimwald Assistant. Check USB/Wi-Fi connection.");
                    }
                });
    }

    private void setChatSending(boolean sending) {
        btnSendChat.setEnabled(!sending);
        btnQuickOverdue.setEnabled(!sending);
        btnQuickStock.setEnabled(!sending);
        btnQuickPolicy.setEnabled(!sending);
        tvChatTyping.setVisibility(sending ? View.VISIBLE : View.GONE);
    }

    private void appendUserBubble(String message) {
        LinearLayout bubble = createBubbleBox(
                ContextCompat.getColor(this, R.color.ga_emerald),
                0,
                Gravity.END
        );

        int maxBubbleTextWidth = (int) (getResources().getDisplayMetrics().widthPixels * 0.78f);

        TextView tvMessage = new TextView(this);
        tvMessage.setLayoutParams(new LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.WRAP_CONTENT,
                LinearLayout.LayoutParams.WRAP_CONTENT
        ));
        tvMessage.setMaxWidth(maxBubbleTextWidth);
        tvMessage.setLineSpacing(dp(2), 1.0f);
        tvMessage.setText(message);
        tvMessage.setTextColor(Color.WHITE);
        tvMessage.setTextSize(TypedValue.COMPLEX_UNIT_SP, 14);
        bubble.addView(tvMessage);

        llChatMessages.addView(bubble);
        scrollChatToBottom();
    }

    private void appendAssistantBubble(String message, String caption) {
        LinearLayout bubble = createBubbleBox(
                ContextCompat.getColor(this, R.color.white),
                Color.parseColor("#E0DDD3"),
                Gravity.START
        );

        int maxBubbleTextWidth = (int) (getResources().getDisplayMetrics().widthPixels * 0.78f);

        TextView tvMessage = new TextView(this);
        tvMessage.setLayoutParams(new LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.WRAP_CONTENT,
                LinearLayout.LayoutParams.WRAP_CONTENT
        ));
        tvMessage.setMaxWidth(maxBubbleTextWidth);
        tvMessage.setLineSpacing(dp(2), 1.0f);
        tvMessage.setText(message);
        tvMessage.setTextColor(ContextCompat.getColor(this, R.color.ga_charcoal));
        tvMessage.setTextSize(TypedValue.COMPLEX_UNIT_SP, 14);
        bubble.addView(tvMessage);

        if (caption != null && !caption.isEmpty()) {
            TextView tvCaption = new TextView(this);
            tvCaption.setText(caption);
            tvCaption.setTextColor(Color.parseColor("#6B7280"));
            tvCaption.setTextSize(TypedValue.COMPLEX_UNIT_SP, 11);
            LinearLayout.LayoutParams capParams = new LinearLayout.LayoutParams(
                    LinearLayout.LayoutParams.WRAP_CONTENT,
                    LinearLayout.LayoutParams.WRAP_CONTENT
            );
            capParams.topMargin = dp(4);
            tvCaption.setLayoutParams(capParams);
            bubble.addView(tvCaption);
        }

        llChatMessages.addView(bubble);
        scrollChatToBottom();
    }

    private void appendErrorBubble(String notice) {
        LinearLayout bubble = createBubbleBox(
                Color.parseColor("#FDECEC"),
                Color.parseColor("#E5A1A1"),
                Gravity.START
        );

        int maxBubbleTextWidth = (int) (getResources().getDisplayMetrics().widthPixels * 0.78f);

        TextView tvNotice = new TextView(this);
        tvNotice.setLayoutParams(new LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.WRAP_CONTENT,
                LinearLayout.LayoutParams.WRAP_CONTENT
        ));
        tvNotice.setMaxWidth(maxBubbleTextWidth);
        tvNotice.setLineSpacing(dp(2), 1.0f);
        tvNotice.setText(notice);
        tvNotice.setTextColor(ContextCompat.getColor(this, R.color.ga_danger));
        tvNotice.setTextSize(TypedValue.COMPLEX_UNIT_SP, 13);
        bubble.addView(tvNotice);

        llChatMessages.addView(bubble);
        scrollChatToBottom();
    }

    private LinearLayout createBubbleBox(int fillColor, int strokeColor, int gravity) {
        LinearLayout bubble = new LinearLayout(this);
        bubble.setOrientation(LinearLayout.VERTICAL);
        bubble.setPadding(dp(12), dp(10), dp(12), dp(10));

        GradientDrawable bg = new GradientDrawable();
        bg.setColor(fillColor);
        bg.setCornerRadius(dp(14));
        if (strokeColor != 0) {
            bg.setStroke(dp(1), strokeColor);
        }
        bubble.setBackground(bg);

        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.WRAP_CONTENT,
                LinearLayout.LayoutParams.WRAP_CONTENT
        );
        params.gravity = gravity;
        params.bottomMargin = dp(10);
        if (gravity == Gravity.END) {
            params.leftMargin = dp(48);
        } else {
            params.rightMargin = dp(48);
        }
        bubble.setLayoutParams(params);
        return bubble;
    }

    private void scrollChatToBottom() {
        svChatMessages.post(() -> svChatMessages.fullScroll(View.FOCUS_DOWN));
    }

    private int dp(int value) {
        return Math.round(TypedValue.applyDimension(
                TypedValue.COMPLEX_UNIT_DIP,
                value,
                getResources().getDisplayMetrics()
        ));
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