package com.plv.grimwald;

import android.content.Intent;
import android.os.Bundle;
import android.view.View;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.TextView;
import android.widget.Toast;

import androidx.appcompat.app.AppCompatActivity;
import androidx.core.content.ContextCompat;

import com.plv.grimwald.network.ApiClient;
import com.plv.grimwald.network.Models;
import com.plv.grimwald.network.SessionManager;

import java.util.Locale;

import retrofit2.Call;
import retrofit2.Callback;
import retrofit2.Response;

public class RentalDetailActivity extends AppCompatActivity {

    private TextView tvDetailRentalNo;
    private TextView tvDetailMeta;
    private TextView tvDetailItems;
    private LinearLayout llReturnBox;
    private TextView tvLateFeePreview;
    private EditText etLateFeeCash;
    private Button btnProcessReturn;

    private int rentalId;
    private Models.RentalDetail currentRental;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_rental_detail);

        rentalId = getIntent().getIntExtra("rental_id", 0);
        if (rentalId <= 0) {
            Toast.makeText(this, "Invalid rental ID.", Toast.LENGTH_SHORT).show();
            finish();
            return;
        }

        tvDetailRentalNo = findViewById(R.id.tvDetailRentalNo);
        tvDetailMeta = findViewById(R.id.tvDetailMeta);
        tvDetailItems = findViewById(R.id.tvDetailItems);
        llReturnBox = findViewById(R.id.llReturnBox);
        tvLateFeePreview = findViewById(R.id.tvLateFeePreview);
        etLateFeeCash = findViewById(R.id.etLateFeeCash);
        btnProcessReturn = findViewById(R.id.btnProcessReturn);

        tvDetailRentalNo.setText("Loading...");
        tvDetailMeta.setText("");
        tvDetailItems.setText("");
        llReturnBox.setVisibility(View.GONE);

        btnProcessReturn.setOnClickListener(v -> submitReturn());

        loadRentalDetail();
    }

    private void loadRentalDetail() {
        ApiClient.getService(this).getRental(rentalId)
                .enqueue(new Callback<Models.ApiResponse<Models.RentalDetail>>() {
                    @Override
                    public void onResponse(Call<Models.ApiResponse<Models.RentalDetail>> call,
                                           Response<Models.ApiResponse<Models.RentalDetail>> resp) {
                        if (handleAuthFailure(resp)) {
                            return;
                        }
                        if (resp.isSuccessful() && resp.body() != null && resp.body().success && resp.body().data != null) {
                            currentRental = resp.body().data;
                            bindRental(currentRental);
                        } else {
                            Toast.makeText(RentalDetailActivity.this, ApiClient.parseError(resp), Toast.LENGTH_LONG).show();
                            finish();
                        }
                    }

                    @Override
                    public void onFailure(Call<Models.ApiResponse<Models.RentalDetail>> call, Throwable t) {
                        Toast.makeText(RentalDetailActivity.this, "Network error: " + t.getMessage(), Toast.LENGTH_LONG).show();
                        finish();
                    }
                });
    }

    private void bindRental(Models.RentalDetail d) {
        tvDetailRentalNo.setText(safe(d.rental_no));

        boolean isBorrowed = "Borrowed".equalsIgnoreCase(d.status);
        String statusDisplay = safe(d.status);
        if (d.is_overdue == 1 || (isBorrowed && d.overdue_days > 0)) {
            statusDisplay = statusDisplay + " — OVERDUE";
        }

        StringBuilder meta = new StringBuilder();
        meta.append("Patron: ").append(safe(d.patron_name));
        if (d.patron_no != null && !d.patron_no.trim().isEmpty()) {
            meta.append(" (").append(d.patron_no.trim()).append(")");
        }
        meta.append("\nVenue: ").append(safe(d.event_venue));
        meta.append("\nRental Date: ").append(safe(d.rental_date));
        meta.append("\nDue Date: ").append(safe(d.due_date))
                .append(" (").append(d.rental_days).append(d.rental_days == 1 ? " day)" : " days)");
        if (d.return_date != null && !d.return_date.trim().isEmpty()) {
            meta.append("\nReturn Date: ").append(d.return_date.trim());
        }
        meta.append("\nStaff: ").append(safe(d.staff_name));
        meta.append("\nStatus: ").append(statusDisplay);
        meta.append(String.format(Locale.US, "\nSubtotal: ₱%,.2f", d.subtotal));
        if (isBorrowed && d.estimated_late_fee > 0) {
            meta.append(String.format(Locale.US, "\nLate Fee: ₱%,.2f (estimated)", d.estimated_late_fee));
        } else {
            meta.append(String.format(Locale.US, "\nLate Fee: ₱%,.2f", d.late_fee));
        }
        meta.append(String.format(Locale.US, "\nTotal: ₱%,.2f", d.total));
        String remarksText = (d.remarks != null && !d.remarks.trim().isEmpty()) ? d.remarks.trim() : "None";
        meta.append("\nRemarks: ").append(remarksText);

        tvDetailMeta.setText(meta.toString());

        // Populate line items: name x qty @ ₱rate = ₱line_total
        StringBuilder itemsSb = new StringBuilder();
        if (d.items != null && !d.items.isEmpty()) {
            for (int i = 0; i < d.items.size(); i++) {
                Models.RentalLine line = d.items.get(i);
                if (i > 0) {
                    itemsSb.append("\n");
                }
                itemsSb.append(String.format(Locale.US, "%s x %d @ ₱%,.2f = ₱%,.2f",
                        safe(line.name), line.qty, line.daily_rate, line.line_total));
            }
        } else {
            itemsSb.append("No items recorded.");
        }
        tvDetailItems.setText(itemsSb.toString());

        // Show return section only when Borrowed
        if (isBorrowed) {
            llReturnBox.setVisibility(View.VISIBLE);
            if (d.estimated_late_fee > 0) {
                tvLateFeePreview.setText(String.format(Locale.US,
                        "Overdue by %d %s — Estimated Late Fee: ₱%,.2f",
                        d.overdue_days,
                        d.overdue_days == 1 ? "day" : "days",
                        d.estimated_late_fee));
                tvLateFeePreview.setTextColor(ContextCompat.getColor(this, R.color.ga_danger));
                etLateFeeCash.setVisibility(View.VISIBLE);
            } else {
                tvLateFeePreview.setText("On-time return — no late fee due.");
                tvLateFeePreview.setTextColor(ContextCompat.getColor(this, R.color.ga_emerald));
                etLateFeeCash.setVisibility(View.GONE);
            }
        } else {
            llReturnBox.setVisibility(View.GONE);
        }
    }

    private void submitReturn() {
        if (currentRental == null) {
            return;
        }

        double cash = 0.0;
        if (currentRental.estimated_late_fee > 0) {
            String rawCash = etLateFeeCash.getText().toString().trim();
            if (rawCash.isEmpty()) {
                Toast.makeText(this, "Please enter late fee cash tendered.", Toast.LENGTH_SHORT).show();
                etLateFeeCash.requestFocus();
                return;
            }
            try {
                cash = Double.parseDouble(rawCash);
            } catch (NumberFormatException e) {
                Toast.makeText(this, "Invalid late fee cash amount.", Toast.LENGTH_SHORT).show();
                etLateFeeCash.requestFocus();
                return;
            }
            if (cash < currentRental.estimated_late_fee) {
                Toast.makeText(this,
                        String.format(Locale.US, "Cash tendered must be at least ₱%,.2f.", currentRental.estimated_late_fee),
                        Toast.LENGTH_LONG).show();
                etLateFeeCash.requestFocus();
                return;
            }
        }

        btnProcessReturn.setEnabled(false);
        btnProcessReturn.setText("PROCESSING...");

        ApiClient.getService(this)
                .processReturn(new Models.ReturnRequest(rentalId, cash, ""))
                .enqueue(new Callback<Models.ApiResponse<Models.ReturnResult>>() {
                    @Override
                    public void onResponse(Call<Models.ApiResponse<Models.ReturnResult>> call,
                                           Response<Models.ApiResponse<Models.ReturnResult>> resp) {
                        btnProcessReturn.setEnabled(true);
                        btnProcessReturn.setText("CONFIRM RETURN");

                        if (handleAuthFailure(resp)) {
                            return;
                        }

                        if (resp.isSuccessful() && resp.body() != null && resp.body().success && resp.body().data != null) {
                            Models.ReturnResult r = resp.body().data;
                            String receiptText = buildReturnReceipt(currentRental, r);

                            Intent i = new Intent(RentalDetailActivity.this, ReceiptActivity.class);
                            i.putExtra("heading", "Return Processed");
                            i.putExtra("receipt_text", receiptText);
                            startActivity(i);
                            finish();
                        } else {
                            Toast.makeText(RentalDetailActivity.this, ApiClient.parseError(resp), Toast.LENGTH_LONG).show();
                        }
                    }

                    @Override
                    public void onFailure(Call<Models.ApiResponse<Models.ReturnResult>> call, Throwable t) {
                        btnProcessReturn.setEnabled(true);
                        btnProcessReturn.setText("CONFIRM RETURN");
                        Toast.makeText(RentalDetailActivity.this, "Network error: " + t.getMessage(), Toast.LENGTH_LONG).show();
                    }
                });
    }

    private String buildReturnReceipt(Models.RentalDetail detail, Models.ReturnResult result) {
        StringBuilder sb = new StringBuilder();
        sb.append("GRIMWALD ATELIER\nTheatrical Costume & Curio House\n");
        sb.append("--------------------------------\n");
        sb.append("RETURN RECEIPT\n");
        sb.append("Rental #: ").append(safe(result.rental_no)).append("\n");
        sb.append("Patron:   ").append(safe(detail.patron_name)).append("\n");
        sb.append("Venue:    ").append(safe(detail.event_venue)).append("\n");
        sb.append("Returned: ").append(safe(result.return_date)).append("\n");
        sb.append("Overdue:  ").append(result.overdue_days)
                .append(result.overdue_days == 1 ? " day\n" : " days\n");
        sb.append("--------------------------------\n");
        if (detail.items != null) {
            for (Models.RentalLine line : detail.items) {
                sb.append(String.format(Locale.US, "%s x%d  ₱%,.2f\n",
                        safe(line.name), line.qty, line.line_total));
            }
        }
        sb.append("--------------------------------\n");
        sb.append(String.format(Locale.US, "SUBTOTAL: ₱%,.2f\n", result.subtotal));
        sb.append(String.format(Locale.US, "LATE FEE: ₱%,.2f\n", result.late_fee));
        sb.append(String.format(Locale.US, "TOTAL:    ₱%,.2f\n", result.total));
        if (result.late_fee > 0) {
            sb.append(String.format(Locale.US, "FEE CASH: ₱%,.2f\n", result.late_fee_cash));
            sb.append(String.format(Locale.US, "CHANGE:   ₱%,.2f\n", result.late_fee_change));
        }
        sb.append("--------------------------------\n");
        sb.append("Status:   ").append(safe(result.status)).append("\n");
        return sb.toString();
    }

    private boolean handleAuthFailure(Response<?> resp) {
        if (resp.code() == 401 || resp.code() == 403) {
            new SessionManager(this).clear();
            Toast.makeText(this, "Session expired. Please log in again.", Toast.LENGTH_LONG).show();
            Intent intent = new Intent(this, LoginActivity.class);
            intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK);
            startActivity(intent);
            finish();
            return true;
        }
        return false;
    }

    private String safe(String value) {
        return value != null ? value : "";
    }
}
