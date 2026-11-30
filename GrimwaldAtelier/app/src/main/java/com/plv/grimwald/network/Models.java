package com.plv.grimwald.network;

import java.util.List;

public class Models {

    public static class ApiResponse<T> {
        public boolean success;
        public String message;
        public T data;
    }

    public static class LoginRequest {
        public String username;
        public String password;
        public String client = "mobile";

        public LoginRequest(String u, String p) {
            this.username = u;
            this.password = p;
        }
    }

    public static class LoginData {
        public String token;
        public String expires_at;
        public User user;
    }

    public static class User {
        public int id;
        public String full_name;
        public String username;
        public String role;
        public String status;
    }

    public static class Patron {
        public int id;
        public String patron_no;
        public String full_name;
        public String affiliation;
        public String contact_no;

        @Override
        public String toString() {
            return full_name + " (" + patron_no + ")";
        }
    }

    public static class CatalogItem {
        public int id;
        public String code;
        public String name;
        public String category;
        public double daily_rate;
        public double late_fee_per_day;
        public int total_qty;
        public int available_qty;

        @Override
        public String toString() {
            return name + " (₱" + String.format("%.2f", daily_rate) + "/day • " + available_qty + " left)";
        }
    }

    public static class RentalSummary {
        public int id;
        public String rental_no;
        public String patron_name;
        public String rental_date;
        public String due_date;
        public String event_venue;
        public int rental_days;
        public double total;
        public String status;
        public int is_overdue;
        public String items_summary;
    }

    public static class RentalLine {
        public int item_id;
        public String code;
        public String name;
        public int qty;
        public double daily_rate;
        public double late_fee_per_day;
        public double line_total;
    }

    public static class RentalDetail {
        public int id;
        public String rental_no;
        public String patron_no;
        public String patron_name;
        public String staff_name;
        public String rental_date;
        public String due_date;
        public String return_date;
        public String event_venue;
        public int rental_days;
        public double subtotal;
        public double late_fee;
        public double total;
        public double cash_tendered;
        public double change_amount;
        public String status;
        public int is_overdue;
        public String remarks;
        public int overdue_days;
        public double estimated_late_fee;
        public List<RentalLine> items;
    }

    public static class ItemQty {
        public int item_id;
        public int qty;

        public ItemQty(int itemId, int qty) {
            this.item_id = itemId;
            this.qty = qty;
        }
    }

    public static class CreateRentalRequest {
        public int patron_id;
        public String due_date;
        public String event_venue;
        public double cash_tendered;
        public String remarks;
        public Double late_risk;
        public List<ItemQty> items;
    }

    public static class ReturnRequest {
        public int rental_id;
        public double late_fee_cash;
        public String remarks;

        public ReturnRequest(int rentalId, double cash, String remarks) {
            this.rental_id = rentalId;
            this.late_fee_cash = cash;
            this.remarks = remarks;
        }
    }

    public static class ReturnResult {
        public int rental_id;
        public String rental_no;
        public String return_date;
        public int overdue_days;
        public double subtotal;
        public double late_fee;
        public double total;
        public double late_fee_cash;
        public double late_fee_change;
        public String status;
    }

    public static class RiskRequest {
        public int patron_id;
        public String due_date;
        public List<ItemQty> items;
    }

    public static class RiskData {
        public boolean available;
        public Double score;
        public String band;
    }

    public static class ChatRequest {
        public String question;

        public ChatRequest(String question) {
            this.question = question;
        }
    }

    public static class ChatResponse {
        public String answer;
        public String source;
        public String intent;
    }
}