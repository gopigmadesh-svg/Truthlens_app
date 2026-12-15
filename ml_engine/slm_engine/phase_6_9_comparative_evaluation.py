
import os
import json
from datetime import datetime

BASE_DIR = os.path.dirname(os.path.abspath(__file__))

FILES = {
    "6.6": "phase_6_6_results.json",
    "6.7": "phase_6_7_error_analysis.json",
    "6.8": "phase_6_8_prompt_evaluation_results.json"
}

def load_json(filename):
    path = os.path.join(BASE_DIR, filename)

    with open(path, "r", encoding="utf-8") as f:
        return json.load(f)

def get_accuracy(data):
    value = data.get("accuracy_percent")

    if value is None:
        value = data.get("accuracy", 0)

    value = float(value)

    if 0 <= value <= 1:
        value *= 100

    return value

def count_value(value):
    if isinstance(value, list):
        return len(value)
    if isinstance(value, (int, float)):
        return int(value)
    return 0

def main():

    print("=" * 65)
    print("TRUTHLENS PHASE 6.9 - COMPARATIVE EVALUATION")
    print("=" * 65)

    data_66 = load_json(FILES["6.6"])
    data_67 = load_json(FILES["6.7"])
    data_68 = load_json(FILES["6.8"])

    accuracy_66 = get_accuracy(data_66)
    accuracy_68 = get_accuracy(data_68)

    correct_66 = data_66.get("correct", 0)
    wrong_66 = data_66.get("wrong", 0)

    correct_68 = data_68.get("correct", 0)
    wrong_68 = data_68.get("wrong", 0)
    skipped_68 = data_68.get("skipped", 0)
    evaluated_68 = data_68.get("evaluated_claims", 0)

    wrong_67 = count_value(data_67.get("wrong_predictions", 0))

    latency_66 = data_66.get("average_latency", 0)
    latency_68 = data_68.get("average_latency_sec", 0)

    print("\nPHASE COMPARISON")
    print("-" * 65)

    print(f"{'Metric':<25}{'Phase 6.6':<18}{'Phase 6.8':<18}")
    print("-" * 65)

    print(f"{'Accuracy':<25}{accuracy_66:.2f}%{'':<12}{accuracy_68:.2f}%")
    print(f"{'Correct':<25}{correct_66:<18}{correct_68}")
    print(f"{'Wrong':<25}{wrong_66:<18}{wrong_68}")
    print(f"{'Evaluated':<25}{data_66.get('total_claims', 0):<18}{evaluated_68}")
    print(f"{'Skipped':<25}{0:<18}{skipped_68}")
    print(f"{'Avg Latency (sec)':<25}{latency_66:<18}{latency_68}")

    print("\nPHASE 6.7 ERROR ANALYSIS")
    print("-" * 65)
    print("Wrong predictions identified:", wrong_67)

    improvement = accuracy_68 - accuracy_66

    print("\nACCURACY CHANGE")
    print("-" * 65)

    if improvement > 0:
        print(f"Accuracy increased by {improvement:.2f} percentage points")
    elif improvement < 0:
        print(f"Accuracy decreased by {abs(improvement):.2f} percentage points")
    else:
        print("Accuracy remained unchanged")

    print("\nPHASE 6.8 ERROR SUMMARY")
    print("-" * 65)
    print("Evaluated claims :", evaluated_68)
    print("Correct         :", correct_68)
    print("Wrong           :", wrong_68)
    print("Skipped         :", skipped_68)
    print("Accuracy        :", f"{accuracy_68:.2f}%")
    print("Average latency :", f"{latency_68:.3f} sec")

    report = {
        "phase": "6.9",
        "evaluation_type": "comparative_evaluation",
        "generated_at": datetime.now().isoformat(),
        "phase_6_6": {
            "accuracy_percent": accuracy_66,
            "correct": correct_66,
            "wrong": wrong_66,
            "total_claims": data_66.get("total_claims", 0),
            "average_latency": latency_66
        },
        "phase_6_7": {
            "wrong_predictions": wrong_67,
            "confusion_patterns": data_67.get("confusion_patterns", {}),
            "expected_label_errors": data_67.get("expected_label_errors", {}),
            "predicted_label_errors": data_67.get("predicted_label_errors", {})
        },
        "phase_6_8": {
            "accuracy_percent": accuracy_68,
            "evaluated_claims": evaluated_68,
            "correct": correct_68,
            "wrong": wrong_68,
            "skipped": skipped_68,
            "average_latency_sec": latency_68,
            "confusion_matrix": data_68.get("confusion_matrix", {})
        },
        "accuracy_change_percentage_points": round(improvement, 2),
        "comparison_note": (
            "Phase 6.6 and Phase 6.8 may use different evaluated claim sets. "
            "Accuracy change should not be treated as a controlled prompt improvement "
            "comparison unless the evaluation sets and label handling are matched."
        )
    }

    output_path = os.path.join(
        BASE_DIR,
        "phase_6_9_comparative_evaluation_results.json"
    )

    with open(output_path, "w", encoding="utf-8") as f:
        json.dump(report, f, indent=4, ensure_ascii=False)

    print("\n" + "=" * 65)
    print("PHASE 6.9 COMPARISON COMPLETED")
    print("=" * 65)
    print("Report saved to:")
    print(output_path)

if __name__ == "__main__":
    main()
