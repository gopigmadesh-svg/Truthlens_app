
import os
import json
from collections import Counter

BASE_DIR = os.path.dirname(os.path.abspath(__file__))

FILE_66 = "phase_6_6_results.json"
FILE_68 = "phase_6_8_prompt_evaluation_results.json"

def load_results(filename):
    path = os.path.join(BASE_DIR, filename)

    with open(path, "r", encoding="utf-8") as f:
        data = json.load(f)

    return data

def normalize_label(label):
    if label is None:
        return "UNKNOWN"

    return str(label).strip().upper()

def main():

    print("=" * 65)
    print("TRUTHLENS PHASE 6.10 - FAIR COMPARISON")
    print("=" * 65)

    data_66 = load_results(FILE_66)
    data_68 = load_results(FILE_68)

    results_66 = data_66.get("results", [])
    results_68 = data_68.get("results", [])

    # Map results using Claim ID
    map_66 = {item["id"]: item for item in results_66}
    map_68 = {item["id"]: item for item in results_68}

    common_ids = sorted(set(map_66) & set(map_68))

    comparable = []
    excluded = []

    for claim_id in common_ids:

        old = map_66[claim_id]
        new = map_68[claim_id]

        expected_66 = normalize_label(old.get("expected"))
        expected_68 = normalize_label(new.get("expected"))

        predicted_66 = normalize_label(old.get("predicted"))
        predicted_68 = normalize_label(new.get("predicted"))

        # Only compare records with matching ground-truth labels
        if expected_66 != expected_68:
            excluded.append({
                "id": claim_id,
                "reason": "Expected labels do not match",
                "expected_66": expected_66,
                "expected_68": expected_68
            })
            continue

        # Exclude skipped / undetected records from fair accuracy comparison
        if expected_66 == "UNDETECTED":
            excluded.append({
                "id": claim_id,
                "reason": "Undetected ground-truth label"
            })
            continue

        comparable.append({
            "id": claim_id,
            "expected": expected_66,
            "predicted_66": predicted_66,
            "predicted_68": predicted_68,
            "correct_66": predicted_66 == expected_66,
            "correct_68": predicted_68 == expected_68,
            "latency_66": old.get("latency", 0),
            "latency_68": new.get("latency_sec", 0)
        })

    total = len(comparable)

    correct_66 = sum(item["correct_66"] for item in comparable)
    correct_68 = sum(item["correct_68"] for item in comparable)

    wrong_66 = total - correct_66
    wrong_68 = total - correct_68

    accuracy_66 = (correct_66 / total * 100) if total else 0
    accuracy_68 = (correct_68 / total * 100) if total else 0

    improvement = accuracy_68 - accuracy_66

    # Prediction transitions
    improved = []
    regressed = []
    unchanged = []

    for item in comparable:

        if not item["correct_66"] and item["correct_68"]:
            improved.append(item)

        elif item["correct_66"] and not item["correct_68"]:
            regressed.append(item)

        else:
            unchanged.append(item)

    latency_66_values = [
        item["latency_66"] for item in comparable
        if isinstance(item["latency_66"], (int, float))
    ]

    latency_68_values = [
        item["latency_68"] for item in comparable
        if isinstance(item["latency_68"], (int, float))
    ]

    avg_latency_66 = (
        sum(latency_66_values) / len(latency_66_values)
        if latency_66_values else 0
    )

    avg_latency_68 = (
        sum(latency_68_values) / len(latency_68_values)
        if latency_68_values else 0
    )

    # Print fair comparison
    print("\nFAIR COMPARISON SUMMARY")
    print("-" * 65)

    print("Common claim IDs       :", len(common_ids))
    print("Fairly comparable     :", total)
    print("Excluded              :", len(excluded))

    print("\nPHASE 6.6")
    print("Correct               :", correct_66)
    print("Wrong                 :", wrong_66)
    print("Accuracy               :", f"{accuracy_66:.2f}%")
    print("Average latency        :", f"{avg_latency_66:.3f} sec")

    print("\nPHASE 6.8")
    print("Correct               :", correct_68)
    print("Wrong                 :", wrong_68)
    print("Accuracy               :", f"{accuracy_68:.2f}%")
    print("Average latency        :", f"{avg_latency_68:.3f} sec")

    print("\nACCURACY CHANGE")
    print("-" * 65)
    print(f"Change: {improvement:+.2f} percentage points")

    print("\nPREDICTION TRANSITIONS")
    print("-" * 65)
    print("Wrong -> Correct      :", len(improved))
    print("Correct -> Wrong      :", len(regressed))
    print("No correctness change :", len(unchanged))

    print("\nIMPROVED CLAIMS")
    for item in improved:
        print(
            item["id"],
            "| Expected:", item["expected"],
            "| Phase 6.6:", item["predicted_66"],
            "| Phase 6.8:", item["predicted_68"]
        )

    print("\nREGRESSED CLAIMS")
    for item in regressed:
        print(
            item["id"],
            "| Expected:", item["expected"],
            "| Phase 6.6:", item["predicted_66"],
            "| Phase 6.8:", item["predicted_68"]
        )

    # Save report
    report = {
        "phase": "6.10",
        "evaluation_type": "fair_comparison",
        "common_claim_ids": len(common_ids),
        "comparable_claims": total,
        "excluded_claims": excluded,
        "phase_6_6": {
            "correct": correct_66,
            "wrong": wrong_66,
            "accuracy_percent": round(accuracy_66, 2),
            "average_latency_sec": round(avg_latency_66, 4)
        },
        "phase_6_8": {
            "correct": correct_68,
            "wrong": wrong_68,
            "accuracy_percent": round(accuracy_68, 2),
            "average_latency_sec": round(avg_latency_68, 4)
        },
        "accuracy_change_percentage_points": round(improvement, 2),
        "wrong_to_correct": improved,
        "correct_to_wrong": regressed,
        "unchanged": unchanged,
        "all_comparable_results": comparable
    }

    output_file = os.path.join(
        BASE_DIR,
        "phase_6_10_fair_comparison_results.json"
    )

    with open(output_file, "w", encoding="utf-8") as f:
        json.dump(report, f, indent=4, ensure_ascii=False)

    print("\n" + "=" * 65)
    print("PHASE 6.10 COMPLETED")
    print("=" * 65)
    print("Report saved to:")
    print(output_file)

if __name__ == "__main__":
    main()
