package com.plv.grimwald;

import android.content.Intent;
import android.os.Bundle;
import android.widget.TextView;

import androidx.appcompat.app.AppCompatActivity;

public class ReceiptActivity extends AppCompatActivity {

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_receipt);

        String heading = getIntent().getStringExtra("heading");
        String body = getIntent().getStringExtra("receipt_text");

        if (heading != null) ((TextView) findViewById(R.id.tvReceiptHeading)).setText(heading);
        ((TextView) findViewById(R.id.tvReceiptBody)).setText(body != null ? body : "");

        findViewById(R.id.btnShareReceipt).setOnClickListener(v -> {
            Intent share = new Intent(Intent.ACTION_SEND);
            share.setType("text/plain");
            share.putExtra(Intent.EXTRA_SUBJECT, "Grimwald Atelier Receipt");
            share.putExtra(Intent.EXTRA_TEXT, body);
            startActivity(Intent.createChooser(share, "Share Receipt"));
        });

        findViewById(R.id.btnDone).setOnClickListener(v -> finish());
    }
}