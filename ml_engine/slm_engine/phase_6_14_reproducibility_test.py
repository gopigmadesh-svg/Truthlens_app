
import os
import sys
import json
import time
import re
from pathlib import Path
from datetime import datetime

# =========================================================
# TRUTHLENS PHASE 6.14
# INDEPENDENT REPRODUCIBILITY TEST
# =========================================================

BASE_DIR = Path(__file__).resolve().parent

sys.path.insert(0, str(BASE_DIR))

from slm_predictor import TruthLensSlmPredictor

DATASET_PATH = BASE_DIR / "dataset" / "truthlens_unseen_eval.jsonl"

BASELINE_PATH = BASE_DIR / "phase_6_8_prompt_evaluation_results.json"

OUTPUT_PATH = BASE_DIR / "phase_6_14_reproducibility_results.json"

# ---------------------------------------------------------
# SAME SYSTEM PROMPT AS PHASE 6.8
# ---------------------------------------------------------

SYSTEM_PROMPT = """
You are TruthLens AI, an objective evidence-based fact-checking assistant.

Analyze claims carefully using only the evidence provided.
Do not invent facts, sources, or evidence.

Use exactly one of these classifications:

TRUE:
Reliable evidence supports the claim.

FALSE:
Reliable evidence directly contradicts the claim.

MISLEADING:
The claim contains some truth but presents information in a
distorted, incomplete, or contextually incorrect way.

UNVERIFIED:
The claim cannot be confirmed because sufficient reliable
evidence is unavailable.

UNKNOWN:
Available information is insufficient to determine the claim's status.

IMPORTANT RULES:
- Missing evidence alone does not prove a claim is FALSE.
- Do not confuse FALSE with MISLEADING.
- UNVERIFIED and UNKNOWN are different categories.
- Use the evidence supplied in the input.
- Do not invent supporting information.
- Be objective and concise.

OUTPUT FORMAT:

Label: [TRUE/FALSE/MISLEADING/UNVERIFIED/UNKNOWN]

Explanation: [Brief explanation based on the supplied evidence]
"""

# ---------------------------------------------------------
# LABEL EXTRACTION
# ---------------------------------------------------------

def extract_label(text):

    text = str(text).upper()

    if "FALSE & MEDICALLY RISKY" in text:
        return "FALSE"

    match = re.search(
        r"(?:LABEL|VERDICT|CONCLUSION|CLASSIFICATION)"
        r"\s*[:\-]\s*"
        r"(TRUE|FALSE|MISLEADING|UNVERIFIED|UNKNOWN)\b",
        text
    )

    if match:
        return match.group(1)

    matches = re.findall(
        r"\b(TRUE|FALSE|MISLEADING|UNVERIFIED|UNKNOWN)\b",
        text
    )

    if matches:
        return matches[0]

    return "UNDETECTED"


# ---------------------------------------------------------
# DATASET LOADING
# ---------------------------------------------------------

def load_dataset():

    dataset = []

    with open(DATASET_PATH, "r", encoding="utf-8") as file:

        for line in file:

            line = line.strip()

            if line:
                dataset.append(json.loads(line))

    return dataset


# ---------------------------------------------------------
# BASELINE LOADING
# ---------------------------------------------------------

def load_baseline():

    if not BASELINE_PATH.exists():

        print("\nERROR: Phase 6.8 baseline JSON not found.")
        raise SystemExit(1)

    with open(BASELINE_PATH, "r", encoding="utf-8") as file:

        baseline = json.load(file)

    if "results" not in baseline:

        print("\nERROR: Baseline JSON does not contain results.")
        raise SystemExit(1)

    return baseline


# ---------------------------------------------------------
# MAIN EVALUATION
# ---------------------------------------------------------

def run_phase_6_14():

    print("=" * 70)
    print("TRUTHLENS PHASE 6.14 - REPRODUCIBILITY TEST")
    print("=" * 70)

    dataset = load_dataset()
    baseline = load_baseline()

    old_results = baseline["results"]

    old_predictions = {
        item["id"]: item["predicted"]
        for item in old_results
    }

    print("Dataset records :", len(dataset))
    print("Baseline records:", len(old_results))

    print("\nInitializing TruthLens SLM...")

    predictor = TruthLensSlmPredictor()

    results = []

    correct = 0
    wrong = 0
    skipped = 0

    total_latency = 0

    changed_predictions = 0
    unchanged_predictions = 0
    missing_baseline_ids = 0

    # -----------------------------------------------------
    # ACTUAL MODEL RERUN
    # -----------------------------------------------------

    for index, item in enumerate(dataset, start=1):

        claim_id = item.get("id", f"claim-{index}")

        instruction = item.get("instruction", "")
        input_text = item.get("input", "")
        expected_output = item.get("output", "")

        expected_label = extract_label(expected_output)

        prompt = (
            f"Claim evaluation task:\n\n"
            f"{instruction}\n\n"
            f"Evidence and context:\n"
            f"{input_text}\n\n"
            f"Evaluate this claim using the supplied evidence."
            f" Return the classification and a brief explanation."
        )

        print(f"\n[{index}/{len(dataset)}] Claim ID: {claim_id}")

        start_time = time.time()

        response = predictor.generate_chat_response(
            prompt=prompt,
            system_prompt=SYSTEM_PROMPT,
            max_tokens=256,
            temperature=0.7,
            top_p=0.8
        )

        latency = time.time() - start_time
        total_latency += latency

        reply = response.get("reply", "")
        predicted_label = extract_label(reply)

        # ---------------------------------------------
        # COUNT METRICS
        # ---------------------------------------------

        if expected_label == "UNDETECTED":

            skipped += 1
            status = "SKIPPED"

        elif predicted_label == "UNDETECTED":

            wrong += 1
            status = "WRONG"

        elif predicted_label == expected_label:

            correct += 1
            status = "CORRECT"

        else:

            wrong += 1
            status = "WRONG"

        # ---------------------------------------------
        # COMPARE BASELINE
        # ---------------------------------------------

        old_prediction = old_predictions.get(claim_id)

        if old_prediction is None:

            missing_baseline_ids += 1
            comparison = "NO_BASELINE"

        elif old_prediction == predicted_label:

            unchanged_predictions += 1
            comparison = "UNCHANGED"

        else:

            changed_predictions += 1
            comparison = "CHANGED"

        print("Expected       :", expected_label)
        print("Old prediction:", old_prediction)
        print("New prediction:", predicted_label)
        print("Comparison    :", comparison)
        print("Status        :", status)
        print(f"Latency       : {latency:.3f}s")

        results.append({

            "id": claim_id,
            "category": item.get("category", "unknown"),

            "expected": expected_label,

            "old_prediction": old_prediction,
            "new_prediction": predicted_label,

            "prediction_changed": (
                old_prediction != predicted_label
                if old_prediction is not None
                else None
            ),

            "status": status,
            "latency_sec": round(latency, 4),

            "response": reply
        })

    # -----------------------------------------------------
    # NEW RUN METRICS
    # -----------------------------------------------------

    evaluated = correct + wrong

    accuracy = (
        correct / evaluated
        if evaluated > 0
        else 0
    )

    average_latency = (
        total_latency / len(dataset)
        if dataset
        else 0
    )

    # -----------------------------------------------------
    # BASELINE METRICS
    # -----------------------------------------------------

    baseline_accuracy = baseline.get(
        "accuracy_percent", 0
    )

    baseline_latency = baseline.get(
        "average_latency_sec", 0
    )

    accuracy_difference = (
        accuracy * 100 - baseline_accuracy
    )

    latency_difference = (
        average_latency - baseline_latency
    )

    # -----------------------------------------------------
    # FINAL RESULT
    # -----------------------------------------------------

    final_results = {

        "phase": "6.14",

        "phase_name": "Independent Reproducibility Test",

        "timestamp": datetime.now().isoformat(),

        "dataset_records": len(dataset),

        "baseline": {

            "phase": "6.8",

            "accuracy_percent": baseline_accuracy,

            "average_latency_sec": baseline_latency,

            "correct": baseline.get("correct"),

            "wrong": baseline.get("wrong"),

            "skipped": baseline.get("skipped")
        },

        "reproduction": {

            "evaluated": evaluated,

            "correct": correct,

            "wrong": wrong,

            "skipped": skipped,

            "accuracy_percent": round(
                accuracy * 100, 2
            ),

            "average_latency_sec": round(
                average_latency, 4
            )
        },

        "comparison": {

            "accuracy_difference_percentage_points": round(
                accuracy_difference, 2
            ),

            "latency_difference_sec": round(
                latency_difference, 4
            ),

            "unchanged_predictions": unchanged_predictions,

            "changed_predictions": changed_predictions,

            "missing_baseline_ids": missing_baseline_ids
        },

        "settings": {

            "temperature": 0.7,

            "top_p": 0.8,

            "max_tokens": 256,

            "system_prompt": "Same as Phase 6.8"
        },

        "actual_prediction_rerun": True,

        "results": results
    }

    # -----------------------------------------------------
    # SAVE JSON
    # -----------------------------------------------------

    with open(OUTPUT_PATH, "w", encoding="utf-8") as file:

        json.dump(
            final_results,
            file,
            indent=4,
            ensure_ascii=False
        )

    # -----------------------------------------------------
    # SUMMARY
    # -----------------------------------------------------

    print("\n" + "=" * 70)
    print("PHASE 6.14 REPRODUCIBILITY SUMMARY")
    print("=" * 70)

    print("\nORIGINAL PHASE 6.8")
    print("-" * 45)

    print(f"Accuracy        : {baseline_accuracy}%")
    print(f"Average latency : {baseline_latency}s")

    print("\nNEW RERUN")
    print("-" * 45)

    print("Correct        :", correct)
    print("Wrong          :", wrong)
    print("Skipped        :", skipped)

    print(f"Accuracy       : {accuracy * 100:.2f}%")
    print(f"Average latency: {average_latency:.4f}s")

    print("\nREPRODUCIBILITY COMPARISON")
    print("-" * 45)

    print("Unchanged predictions:", unchanged_predictions)
    print("Changed predictions  :", changed_predictions)
    print("Missing baseline IDs :", missing_baseline_ids)

    print(
        "Accuracy difference : "
        f"{accuracy_difference:+.2f} percentage points"
    )

    print(
        "Latency difference : "
        f"{latency_difference:+.4f}s"
    )

    print("\nResults saved to:")
    print(OUTPUT_PATH)

    print("\nPHASE 6.14 COMPLETED")
    print("=" * 70)


# ---------------------------------------------------------
# RUN
# ---------------------------------------------------------

if __name__ == "__main__":

    run_phase_6_14()
