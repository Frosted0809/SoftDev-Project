package com.plv.grimwald;

import android.app.DatePickerDialog;
import android.content.Intent;
import android.graphics.Color;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.text.Editable;
import android.text.TextWatcher;
import android.view.View;
import android.widget.AdapterView;
import android.widget.ArrayAdapter;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.Spinner;
import android.widget.TextView;
import android.widget.Toast;

import androidx.appcompat.app.AppCompatActivity;

import com.plv.grimwald.network.ApiClient;
import com.plv.grimwald.network.Models;

import java.util.ArrayList;
import java.util.Calendar;
import java.util.List;
import java.util.Locale;

import retrofit2.Call;
import retrofit2.Callback;
import retrofit2.Response;

public class NewRentalActivity extends AppCompatActivity {

    private Spinner spPatron, spItem;
    private EditText etVenue, etQty, etCash, etRemarks;
    private Button btnDueDate, btnSave;
    private TextView tvRiskChip, tvError, tvDaysLabel, tvLiveTotal, tvLiveChange;
    private LinearLayout llLines;

    private final List<Models.Patron> patrons = new ArrayList<>();
    private final List<Models.CatalogItem> availableItems = new ArrayList<>();
    private final List<SelectedLine> selectedLines = new ArrayList<>();

    private String dueDateStr = "";
    private int rentalDays = 1;
    private double computedTotal = 0.0;

    // Phase 6: live ML late-return risk state (debounced + cancellable)
    private Double currentLateRisk = null;
    private final Handler riskHandler = new Handler(Looper.getMainLooper());
    private Runnable riskRunnable;
    private Call<Models.ApiResponse<Models.RiskData>> activeRiskCall;

    static class SelectedLine {
        Models.CatalogItem item;
        int qty;
        SelectedLine(Models.CatalogItem item, int qty) { this.item = item; this.qty = qty; }
    }

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_new_rental);

        spPatron = findViewById(R.id.spPatron);
        spItem = findViewById(R.id.spItem);
        etVenue = findViewById(R.id.etVenue);
        etQty = findViewById(R.id.etQty);
        etCash = findViewById(R.id.etCashTendered);
        etRemarks = findViewById(R.id.etRemarks);
        btnDueDate = findViewById(R.id.btnPickDueDate);
        btnSave = findViewById(R.id.btnSaveRental);
        tvRiskChip = findViewById(R.id.tvRiskChip);
        tvError = findViewById(R.id.tvFormError);
        tvDaysLabel = findViewById(R.id.tvDaysLabel);
        tvLiveTotal = findViewById(R.id.tvLiveTotal);
        tvLiveChange = findViewById(R.id.tvLiveChange);
        llLines = findViewById(R.id.llLinesContainer);

        spPatron.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
            @Override
            public void onItemSelected(AdapterView<?> parent, View view, int position, long id) {
                scheduleRiskRefresh();
            }

            @Override
            public void onNothingSelected(AdapterView<?> parent) {
                scheduleRiskRefresh();
            }
        });

        // Default due date = tomorrow (1 day)
        Calendar tomorrow = Calendar.getInstance();
        tomorrow.add(Calendar.DAY_OF_MONTH, 1);
        setDueDate(tomorrow.get(Calendar.YEAR), tomorrow.get(Calendar.MONTH), tomorrow.get(Calendar.DAY_OF_MONTH));

        btnDueDate.setOnClickListener(v -> openDatePicker());
        findViewById(R.id.btnAddLine).setOnClickListener(v -> addSelectedLine());
        btnSave.setOnClickListener(v -> submitRental());

        etCash.addTextChangedListener(new TextWatcher() {
            @Override public void beforeTextChanged(CharSequence s, int a, int b, int c) {}
            @Override public void onTextChanged(CharSequence s, int a, int b, int c) { updateTotals(); }
            @Override public void afterTextChanged(Editable s) {}
        });

        loadDropdownData();
    }

    private void loadDropdownData() {
        ApiClient.getService(this).listPatrons().enqueue(new Callback<Models.ApiResponse<List<Models.Patron>>>() {
            @Override
            public void onResponse(Call<Models.ApiResponse<List<Models.Patron>>> c, Response<Models.ApiResponse<List<Models.Patron>>> r) {
                if (r.isSuccessful() && r.body() != null && r.body().success && r.body().data != null) {
                    patrons.clear();
                    patrons.addAll(r.body().data);
                    spPatron.setAdapter(new ArrayAdapter<>(NewRentalActivity.this, android.R.layout.simple_spinner_dropdown_item, patrons));
                }
            }
            @Override public void onFailure(Call<Models.ApiResponse<List<Models.Patron>>> c, Throwable t) {
                showError("Failed to load patrons.");
            }
        });

        ApiClient.getService(this).listItems(1).enqueue(new Callback<Models.ApiResponse<List<Models.CatalogItem>>>() {
            @Override
            public void onResponse(Call<Models.ApiResponse<List<Models.CatalogItem>>> c, Response<Models.ApiResponse<List<Models.CatalogItem>>> r) {
                if (r.isSuccessful() && r.body() != null && r.body().success && r.body().data != null) {
                    availableItems.clear();
                    availableItems.addAll(r.body().data);
                    spItem.setAdapter(new ArrayAdapter<>(NewRentalActivity.this, android.R.layout.simple_spinner_dropdown_item, availableItems));
                }
            }
            @Override public void onFailure(Call<Models.ApiResponse<List<Models.CatalogItem>>> c, Throwable t) {
                showError("Failed to load available items.");
            }
        });
    }

    private void openDatePicker() {
        Calendar now = Calendar.getInstance();
        DatePickerDialog dlg = new DatePickerDialog(this, (v, y, m, d) -> setDueDate(y, m, d),
                now.get(Calendar.YEAR), now.get(Calendar.MONTH), now.get(Calendar.DAY_OF_MONTH));
        dlg.getDatePicker().setMinDate(now.getTimeInMillis());
        dlg.show();
    }

    private void setDueDate(int y, int m, int d) {
        dueDateStr = String.format(Locale.US, "%04d-%02d-%02d", y, m + 1, d);
        btnDueDate.setText("Due Date: " + dueDateStr);

        Calendar today = Calendar.getInstance();
        today.set(Calendar.HOUR_OF_DAY, 0); today.set(Calendar.MINUTE, 0); today.set(Calendar.SECOND, 0); today.set(Calendar.MILLISECOND, 0);
        Calendar due = Calendar.getInstance();
        due.set(y, m, d, 0, 0, 0); due.set(Calendar.MILLISECOND, 0);

        long diff = (due.getTimeInMillis() - today.getTimeInMillis()) / (1000L * 60 * 60 * 24);
        rentalDays = (int) Math.max(1, diff);
        updateTotals();
        scheduleRiskRefresh();
    }

    private void addSelectedLine() {
        tvError.setVisibility(View.GONE);
        if (availableItems.isEmpty() || spItem.getSelectedItem() == null) {
            showError("No available items to add.");
            return;
        }
        Models.CatalogItem item = (Models.CatalogItem) spItem.getSelectedItem();
        int qty;
        try {
            qty = Integer.parseInt(etQty.getText().toString().trim());
        } catch (NumberFormatException e) {
            showError("Quantity must be greater than 0.");
            return;
        }
        if (qty <= 0) {
            showError("Quantity must be greater than 0.");
            return;
        }
        if (qty > item.available_qty) {
            showError("Only " + item.available_qty + " available for " + item.name + ".");
            return;
        }

        // Merge if already added
        for (SelectedLine line : selectedLines) {
            if (line.item.id == item.id) {
                if (line.qty + qty > item.available_qty) {
                    showError("Only " + item.available_qty + " available for " + item.name + ".");
                    return;
                }
                line.qty += qty;
                renderLines();
                return;
            }
        }
        selectedLines.add(new SelectedLine(item, qty));
        renderLines();
    }

    private void renderLines() {
        llLines.removeAllViews();
        for (int i = 0; i < selectedLines.size(); i++) {
            final int idx = i;
            SelectedLine line = selectedLines.get(i);
            double lineAmt = line.qty * line.item.daily_rate * rentalDays;

            LinearLayout row = new LinearLayout(this);
            row.setOrientation(LinearLayout.HORIZONTAL);
            row.setPadding(10, 8, 10, 8);

            TextView tv = new TextView(this);
            tv.setLayoutParams(new LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f));
            tv.setText(String.format(Locale.US, "%s x%d  (₱%,.2f)", line.item.name, line.qty, lineAmt));

            Button btnRem = new Button(this);
            btnRem.setText("Remove");
            btnRem.setOnClickListener(v -> {
                selectedLines.remove(idx);
                renderLines();
            });

            row.addView(tv);
            row.addView(btnRem);
            llLines.addView(row);
        }
        updateTotals();
        scheduleRiskRefresh();
    }

    private void updateTotals() {
        computedTotal = 0.0;
        for (SelectedLine line : selectedLines) {
            computedTotal += line.qty * line.item.daily_rate * rentalDays;
        }
        tvDaysLabel.setText("TOTAL (" + rentalDays + (rentalDays == 1 ? " day)" : " days)"));
        tvLiveTotal.setText(String.format(Locale.US, "₱%,.2f", computedTotal));

        double cash = 0.0;
        try { cash = Double.parseDouble(etCash.getText().toString().trim()); } catch (Exception ignored) {}
        double change = Math.max(0.0, cash - computedTotal);
        tvLiveChange.setText(String.format(Locale.US, "Change: ₱%,.2f", change));
    }

    private void submitRental() {
        tvError.setVisibility(View.GONE);
        if (patrons.isEmpty() || spPatron.getSelectedItem() == null) {
            showError("Please select a patron.");
            return;
        }
        String venue = etVenue.getText().toString().trim();
        if (venue.isEmpty()) {
            showError("Event venue is required.");
            return;
        }
        if (selectedLines.isEmpty()) {
            showError("Add at least one costume or curio item.");
            return;
        }

        double cash;
        try {
            cash = Double.parseDouble(etCash.getText().toString().trim());
        } catch (NumberFormatException e) {
            showError("Please enter cash tendered.");
            return;
        }
        if (cash < computedTotal) {
            showError("Cash tendered is less than the total.");
            return;
        }

        Models.CreateRentalRequest req = new Models.CreateRentalRequest();
        req.patron_id = ((Models.Patron) spPatron.getSelectedItem()).id;
        req.due_date = dueDateStr;
        req.event_venue = venue;
        req.cash_tendered = cash;
        req.remarks = etRemarks.getText().toString().trim();
        req.late_risk = currentLateRisk;
        req.items = new ArrayList<>();
        for (SelectedLine l : selectedLines) {
            req.items.add(new Models.ItemQty(l.item.id, l.qty));
        }

        btnSave.setEnabled(false);
        ApiClient.getService(this).createRental(req).enqueue(new Callback<Models.ApiResponse<Models.RentalDetail>>() {
            @Override
            public void onResponse(Call<Models.ApiResponse<Models.RentalDetail>> call,
                                   Response<Models.ApiResponse<Models.RentalDetail>> resp) {
                btnSave.setEnabled(true);
                if (resp.isSuccessful() && resp.body() != null && resp.body().success) {
                    Models.RentalDetail d = resp.body().data;
                    StringBuilder sb = new StringBuilder();
                    sb.append("GRIMWALD ATELIER\nTheatrical Costume & Curio House\n");
                    sb.append("--------------------------------\n");
                    sb.append("Rental #: ").append(d.rental_no).append("\n");
                    sb.append("Date:     ").append(d.rental_date).append("\n");
                    sb.append("Patron:   ").append(d.patron_name).append("\n");
                    sb.append("Venue:    ").append(d.event_venue).append("\n");
                    sb.append("Due Date: ").append(d.due_date).append(" (").append(d.rental_days).append("d)\n");
                    if (req.late_risk != null) {
                        sb.append(String.format(Locale.US, "Risk Score: %.1f%%\n", req.late_risk));
                    }
                    sb.append("--------------------------------\n");
                    if (d.items != null) {
                        for (Models.RentalLine line : d.items) {
                            sb.append(String.format(Locale.US, "%s x%d  ₱%,.2f\n", line.name, line.qty, line.line_total));
                        }
                    }
                    sb.append("--------------------------------\n");
                    sb.append(String.format(Locale.US, "TOTAL:    ₱%,.2f\n", d.total));
                    sb.append(String.format(Locale.US, "CASH:     ₱%,.2f\n", d.cash_tendered));
                    sb.append(String.format(Locale.US, "CHANGE:   ₱%,.2f\n", d.change_amount));

                    Intent i = new Intent(NewRentalActivity.this, ReceiptActivity.class);
                    i.putExtra("heading", "Rental Saved");
                    i.putExtra("receipt_text", sb.toString());
                    startActivity(i);
                    finish();
                } else {
                    showError(ApiClient.parseError(resp));
                }
            }

            @Override
            public void onFailure(Call<Models.ApiResponse<Models.RentalDetail>> call, Throwable t) {
                btnSave.setEnabled(true);
                Toast.makeText(NewRentalActivity.this, "Network error: " + t.getMessage(), Toast.LENGTH_LONG).show();
            }
        });
    }

    private void showError(String msg) {
        tvError.setText(msg);
        tvError.setVisibility(View.VISIBLE);
    }

    /**
     * Debounces live ML late-return risk scoring (400ms) and cancels any
     * superseded in-flight request so the chip always reflects current form state.
     * Failures never block saving the rental.
     */
    private void scheduleRiskRefresh() {
        if (riskRunnable != null) {
            riskHandler.removeCallbacks(riskRunnable);
            riskRunnable = null;
        }
        if (activeRiskCall != null) {
            activeRiskCall.cancel();
            activeRiskCall = null;
        }

        if (patrons.isEmpty() || spPatron.getSelectedItem() == null || selectedLines.isEmpty() || dueDateStr.isEmpty()) {
            currentLateRisk = null;
            setRiskChip("Late-Return Risk: Add items to score", "#ECEFF1", "#455A64");
            return;
        }

        currentLateRisk = null;
        setRiskChip("Late-Return Risk: Calculating...", "#ECEFF1", "#455A64");

        riskRunnable = () -> {
            if (isFinishing() || isDestroyed()) {
                return;
            }
            if (patrons.isEmpty() || spPatron.getSelectedItem() == null || selectedLines.isEmpty() || dueDateStr.isEmpty()) {
                currentLateRisk = null;
                setRiskChip("Late-Return Risk: Add items to score", "#ECEFF1", "#455A64");
                return;
            }

            Models.RiskRequest req = new Models.RiskRequest();
            req.patron_id = ((Models.Patron) spPatron.getSelectedItem()).id;
            req.due_date = dueDateStr;
            req.items = new ArrayList<>();
            for (SelectedLine l : selectedLines) {
                req.items.add(new Models.ItemQty(l.item.id, l.qty));
            }

            final Call<Models.ApiResponse<Models.RiskData>> call = ApiClient.getService(NewRentalActivity.this).predictRisk(req);
            activeRiskCall = call;
            call.enqueue(new Callback<Models.ApiResponse<Models.RiskData>>() {
                @Override
                public void onResponse(Call<Models.ApiResponse<Models.RiskData>> c,
                                       Response<Models.ApiResponse<Models.RiskData>> resp) {
                    if (c.isCanceled() || c != activeRiskCall) {
                        return;
                    }
                    activeRiskCall = null;

                    if (resp.isSuccessful() && resp.body() != null && resp.body().success
                            && resp.body().data != null && resp.body().data.available
                            && resp.body().data.score != null) {
                        double score = resp.body().data.score;
                        String band = resp.body().data.band;
                        if (band == null || band.trim().isEmpty()) {
                            band = score >= 65.0 ? "High" : (score >= 35.0 ? "Medium" : "Low");
                        }
                        currentLateRisk = score;

                        String bgHex;
                        String fgHex;
                        if ("High".equalsIgnoreCase(band) || score >= 65.0) {
                            bgHex = "#FDECEA";
                            fgHex = "#C62828";
                        } else if ("Medium".equalsIgnoreCase(band) || score >= 35.0) {
                            bgHex = "#FFF8E1";
                            fgHex = "#9A6700";
                        } else {
                            bgHex = "#E8F5E9";
                            fgHex = "#1B4332";
                        }
                        setRiskChip(String.format(Locale.US, "Late-Return Risk: %s (%.1f%%)", band, score), bgHex, fgHex);
                    } else {
                        currentLateRisk = null;
                        setRiskChip("Late-Return Risk: N/A", "#ECEFF1", "#455A64");
                    }
                }

                @Override
                public void onFailure(Call<Models.ApiResponse<Models.RiskData>> c, Throwable t) {
                    if (c.isCanceled() || c != activeRiskCall) {
                        return;
                    }
                    activeRiskCall = null;
                    currentLateRisk = null;
                    setRiskChip("Late-Return Risk: N/A", "#ECEFF1", "#455A64");
                }
            });
        };
        riskHandler.postDelayed(riskRunnable, 400);
    }

    private void setRiskChip(String text, String bgHex, String textHex) {
        tvRiskChip.setText(text);
        tvRiskChip.setBackgroundColor(Color.parseColor(bgHex));
        tvRiskChip.setTextColor(Color.parseColor(textHex));
    }

    @Override
    protected void onDestroy() {
        if (riskRunnable != null) {
            riskHandler.removeCallbacks(riskRunnable);
            riskRunnable = null;
        }
        if (activeRiskCall != null) {
            activeRiskCall.cancel();
            activeRiskCall = null;
        }
        super.onDestroy();
    }
}