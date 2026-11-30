#!/usr/bin/env python3
"""
Grimwald Atelier — Offline ML Seed Data Generator (Phase 6)
===========================================================

IMPORTANT ACADEMIC HONESTY NOTICE:
This script generates a SYNTHETIC BOOTSTRAP DATASET (N = 500 historical rental
records) for offline model training and academic demonstration. Because Grimwald
Atelier does not yet have 500 real completed historical rentals in production,
these records are simulated using realistic Atelier domain distributions and a
transparent, documented probabilistic risk rule. Once real completed rentals
accumulate in MySQL, real records can replace or augment `ml/training_data.csv`
and `ml/train.py` can be re-run offline without touching the PHP inference code.

Usage (from project root C:\\xampp\\htdocs\\grimwald):
    python ml\\generate_seed_data.py
"""

from __future__ import annotations

import csv
import math
import random
from pathlib import Path

RANDOM_SEED = 42
NUM_RECORDS = 500

COLUMNS = [
    "rental_days",
    "total_qty",
    "subtotal",
    "patron_past_late_rate",
    "has_heavy_curio",
    "is_weekend_due",
    "is_late",
]


def sigmoid(z: float) -> float:
    """Numerically stable logistic sigmoid function."""
    if z >= 0:
        return 1.0 / (1.0 + math.exp(-z))
    exp_z = math.exp(z)
    return exp_z / (1.0 + exp_z)


def sample_rental_days(rng: random.Random) -> int:
    """Sample rental duration in [1, 14] days, weighted toward typical 2-7 day rentals."""
    weights = [
        6,   # 1 day
        12,  # 2 days
        16,  # 3 days
        14,  # 4 days
        12,  # 5 days
        9,   # 6 days
        10,  # 7 days (1 week)
        5,   # 8 days
        4,   # 9 days
        4,   # 10 days
        2,   # 11 days
        2,   # 12 days
        2,   # 13 days
        2,   # 14 days (2 weeks)
    ]
    return rng.choices(range(1, 15), weights=weights, k=1)[0]


def sample_total_qty(rng: random.Random) -> int:
    """Sample total curio quantity in [1, 12], weighted toward 1-6 items."""
    weights = [
        18,  # 1
        20,  # 2
        17,  # 3
        13,  # 4
        10,  # 5
        7,   # 6
        5,   # 7
        3,   # 8
        2,   # 9
        2,   # 10
        1.5, # 11
        1.5, # 12
    ]
    return rng.choices(range(1, 13), weights=weights, k=1)[0]


def sample_patron_past_late_rate(rng: random.Random) -> float:
    """
    Sample historical patron late-return rate in [0.0, 1.0].
    - ~38% clean history (0.0)
    - ~42% occasional late returns (Beta(1.5, 4.5), mostly 0.05-0.45)
    - ~20% frequent late returns (Beta(4.0, 2.0), mostly 0.45-0.95)
    """
    tier = rng.random()
    if tier < 0.38:
        rate = 0.0
    elif tier < 0.80:
        rate = rng.betavariate(1.5, 4.5)
    else:
        rate = rng.betavariate(4.0, 2.0)
    return round(min(max(rate, 0.0), 1.0), 4)


def generate_records(n: int = NUM_RECORDS, seed: int = RANDOM_SEED) -> list[dict[str, float | int]]:
    """
    Generate `n` synthetic Grimwald Atelier rental records using a documented
    domain log-odds rule with Gaussian noise.

    Domain Risk Rule (Log-Odds):
        z = -8.60
            + 9.50 * patron_past_late_rate    # strongest positive driver
            + 0.45 * rental_days              # longer rentals slip more often
            + 2.00 * has_heavy_curio          # heavy/fragile logistics delay returns
            + 0.42 * total_qty                # more curios -> harder inventory pack-up
            + 1.50 * is_weekend_due           # weekend due dates frequently roll to Monday
            + 0.20 * (subtotal / 10000.0)     # modest risk increase on larger PHP orders
            + eps,  where eps ~ Normal(0, 0.45)

        P(is_late = 1) = sigmoid(z)
        is_late ~ Bernoulli(P(is_late = 1))

    This produces a realistic, non-trivial classification task (~32-40% late
    return rate and ~80-88% achievable held-out accuracy).
    """
    rng = random.Random(seed)
    records: list[dict[str, float | int]] = []

    for _ in range(n):
        rental_days = sample_rental_days(rng)
        total_qty = sample_total_qty(rng)
        has_heavy_curio = 1 if rng.random() < 0.35 else 0
        is_weekend_due = 1 if rng.random() < (2.0 / 7.0) else 0
        patron_past_late_rate = sample_patron_past_late_rate(rng)

        # Grimwald Atelier daily curio rates: PHP 150 to PHP 550 / day.
        # Heavy/ornate curios tend toward the upper half of the catalog rate band.
        if has_heavy_curio:
            avg_daily_rate = rng.uniform(300.0, 550.0)
        else:
            avg_daily_rate = rng.uniform(150.0, 420.0)
        subtotal = round(total_qty * avg_daily_rate * rental_days, 2)

        # Documented domain risk log-odds + small Gaussian noise
        noise = rng.gauss(0.0, 0.45)
        log_odds = (
            -8.60
            + 9.50 * patron_past_late_rate
            + 0.45 * rental_days
            + 2.00 * has_heavy_curio
            + 0.42 * total_qty
            + 1.50 * is_weekend_due
            + 0.20 * (subtotal / 10000.0)
            + noise
        )
        prob_late = sigmoid(log_odds)
        is_late = 1 if rng.random() < prob_late else 0

        records.append(
            {
                "rental_days": rental_days,
                "total_qty": total_qty,
                "subtotal": subtotal,
                "patron_past_late_rate": patron_past_late_rate,
                "has_heavy_curio": has_heavy_curio,
                "is_weekend_due": is_weekend_due,
                "is_late": is_late,
            }
        )

    return records


def main() -> None:
    ml_dir = Path(__file__).resolve().parent
    output_path = ml_dir / "training_data.csv"

    records = generate_records(n=NUM_RECORDS, seed=RANDOM_SEED)

    with output_path.open("w", newline="", encoding="utf-8") as f:
        writer = csv.DictWriter(f, fieldnames=COLUMNS)
        writer.writeheader()
        writer.writerows(records)

    late_count = sum(int(r["is_late"]) for r in records)
    late_rate = late_count / len(records)
    print(f"[generate_seed_data] Wrote {len(records)} synthetic bootstrap records to {output_path}")
    print(f"[generate_seed_data] Positive (is_late=1) count: {late_count}/{len(records)} ({late_rate:.2%})")


if __name__ == "__main__":
    main()
