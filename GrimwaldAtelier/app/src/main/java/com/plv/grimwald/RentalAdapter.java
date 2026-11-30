package com.plv.grimwald;

import android.graphics.Color;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.TextView;

import androidx.annotation.NonNull;
import androidx.recyclerview.widget.RecyclerView;

import com.plv.grimwald.network.Models;

import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

public class RentalAdapter extends RecyclerView.Adapter<RentalAdapter.VH> {

    public interface OnRentalClickListener {
        void onClick(Models.RentalSummary rental);
    }

    private final List<Models.RentalSummary> list = new ArrayList<>();
    private final OnRentalClickListener listener;

    public RentalAdapter(OnRentalClickListener listener) {
        this.listener = listener;
    }

    public void setItems(List<Models.RentalSummary> items) {
        list.clear();
        if (items != null) list.addAll(items);
        notifyDataSetChanged();
    }

    @NonNull
    @Override
    public VH onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
        View v = LayoutInflater.from(parent.getContext()).inflate(R.layout.item_rental_card, parent, false);
        return new VH(v);
    }

    @Override
    public void onBindViewHolder(@NonNull VH h, int position) {
        Models.RentalSummary r = list.get(position);
        h.tvNo.setText(r.rental_no);
        h.tvPatron.setText(r.patron_name);
        h.tvItems.setText(r.items_summary != null ? r.items_summary : "");
        h.tvDue.setText("Due: " + r.due_date);
        h.tvTotal.setText(String.format(Locale.US, "₱%,.2f", r.total));

        if (r.is_overdue == 1) {
            h.tvStatus.setText("Overdue");
            h.tvStatus.setBackgroundColor(Color.parseColor("#C62828"));
        } else if ("Returned".equalsIgnoreCase(r.status)) {
            h.tvStatus.setText("Returned");
            h.tvStatus.setBackgroundColor(Color.parseColor("#616161"));
        } else {
            h.tvStatus.setText("Borrowed");
            h.tvStatus.setBackgroundColor(Color.parseColor("#1B4332"));
        }

        h.itemView.setOnClickListener(v -> listener.onClick(r));
    }

    @Override
    public int getItemCount() { return list.size(); }

    static class VH extends RecyclerView.ViewHolder {
        TextView tvNo, tvStatus, tvPatron, tvItems, tvDue, tvTotal;
        VH(@NonNull View v) {
            super(v);
            tvNo = v.findViewById(R.id.tvRentalNo);
            tvStatus = v.findViewById(R.id.tvStatusBadge);
            tvPatron = v.findViewById(R.id.tvPatronName);
            tvItems = v.findViewById(R.id.tvItemsSummary);
            tvDue = v.findViewById(R.id.tvDueDate);
            tvTotal = v.findViewById(R.id.tvTotal);
        }
    }
}