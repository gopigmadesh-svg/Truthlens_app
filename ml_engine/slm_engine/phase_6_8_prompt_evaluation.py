
import os
import sys
import json
import time
import re
from pathlib import Path

# --------------------------------------------------
# PATH SETUP
# --------------------------------------------------

BASE_DIR = Path(__file__).resolve().parent

sys.path.insert(0, str(BASE_DIR))

from slm_predictor import TruthLensSlmPredictor

DATASET_PATH = BASE_DIR / "dataset" / "truthlens_unseen_eval.jsonl"

ORIGINAL_RESULTS_PATH = (
    BASE_DIR / "phase_6_8_prompt_evaluation_results.json"
)

OUTPUT_PATH = (
    BASE_DIR / "phase_6_14_reproducibility_results.json"
)

# --------------------------------------------------
# ORIGINAL PHASE 6.8 SYSTEM PROMPT
# --------------------------------------------------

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

# --------------------------------------------------
# LABEL EXTRACTION
# --------------------------------------------------

VALID_LABELS = [
    "TRUE",
    "FALSE",
    "MISLEADING",
    "UNVERIFIED",
    "UNKNOWN"
]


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


# --------------------------------------------------
# LOAD DATASET
# --------------------------------------------------

def load_dataset():

    dataset = []

    with open(DATASET_PATH, "r", encoding="utf-8") as file:

        for line in file:

            line = line.strip()

            if line:
                dataset.append(json.loads(line))

    return dataset


# --------------------------------------------------
# LOAD ORIGINAL PHASE 6.8 RESULTS
# --------------------------------------------------

def load_original_results():

    if not ORIGINAL_RESULTS_PATH.exists():
        print("\nERROR: Original Phase 6.8 results missing.")
        raise SystemExit(1)

    with open(
        ORIGINAL_RESULTS_PATH,
        "r",
        encoding="utf-8"
    ) as file:

        return json.load(file)


# --------------------------------------------------
# REPRODUCIBILITY EVALUATION
# --------------------------------------------------

def run_reproducibility():

    print("=" * 65)
    print("TRUTHLENS PHASE 6.14 - REPRODUCIBILITY RERUN")
    print("=" * 65)

    dataset = load_dataset()
    original = load_original_results()

    print(f"Dataset records: {len(dataset)}")
    print("Original results loaded successfully.")

    print("\nInitializing TruthLens SLM...")

    predictor = TruthLensSlmPredictor()

    results = []

    correct = 0
    wrong = 0
    skipped = 0

    total_latency = 0

    # --------------------------------------------------
    # RE-RUN ORIGINAL EVALUATION
    # --------------------------------------------------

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

        print(f"Expected   : {expected_label}")
        print(f"Predicted : {predicted_label}")
        print(f"Status    : {status}")
        print(f"Latency   : {latency:.3f}s")

        results.append({
            "id": claim_id,
            "category": item.get("category", "unknown"),
            "expected": expected_label,
            "predicted": predicted_label,
            "correct": predicted_label == expected_label,
            "latency_sec": round(latency, 3),
            "response": reply
        })

    # --------------------------------------------------
    # RE-RUN METRICS
    # --------------------------------------------------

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

    # --------------------------------------------------
    # CLAIM-BY-CLAIM COMPARISON
    # --------------------------------------------------

    original_results = original.get("results", [])

    original_map = {
        item["id"]: item
        for item in original_results
        if "id" in item
    }

    reproduced_map = {
        item["id"]: item
        for item in results
        if "id" in item
    }

    common_ids = set(original_map) & set(reproduced_map)

    prediction_matches = 0

    prediction_differences = []

    for claim_id in sorted(common_ids):

        old_prediction = original_map[claim_id].get("predicted")
        new_prediction = reproduced_map[claim_id].get("predicted")

        if old_prediction == new_prediction:
            prediction_matches += 1

        else:

            prediction_differences.append({
                "id": claim_id,
                "original_prediction": old_prediction,
                "rerun_prediction": new_prediction
            })

    prediction_agreement = (
        prediction_matches / len(common_ids)
        if common_ids
        else 0
    )

    # --------------------------------------------------
    # COMPARE ORIGINAL AND RERUN METRICS
    # --------------------------------------------------

    original_accuracy = original.get("accuracy_percent", 0)

    rerun_accuracy_percent = round(
        accuracy * 100,
        2
    )

    accuracy_difference = round(
        rerun_accuracy_percent - original_accuracy,
        2
    )

    original_correct = original.get("correct", 0)

    original_latency = original.get(
        "average_latency_sec", 0
    )

    # --------------------------------------------------
    # SAVE RESULTS
    # --------------------------------------------------

    final_results = {

        "phase": "6.14",
        "phase_name": "Reproducibility Rerun",
        "evaluation_type": "repeated_phase_6_8_evaluation",

        "timestamp": time.strftime(
            "%Y-%m-%d %H:%M:%S"
        ),

        "dataset_records": len(dataset),
        "evaluated_claims": evaluated,
        "correct": correct,
        "wrong": wrong,
        "skipped": skipped,

        "rerun_accuracy_percent": rerun_accuracy_percent,
        "rerun_average_latency_sec": round(
            average_latency, 4
        ),

        "original_phase_6_8": {
            "accuracy_percent": original_accuracy,
            "correct": original_correct,
            "average_latency_sec": original_latency
        },

        "comparison": {
            "accuracy_difference_percentage_points":
                accuracy_difference,

            "common_claims": len(common_ids),

            "prediction_matches": prediction_matches,

            "prediction_differences":
                len(prediction_differences),

            "prediction_agreement_percent": round(
                prediction_agreement * 100, 2
            )
        },

        "prediction_difference_details":
            prediction_differences,

        "reproducibility_note": (
            "Repeated evaluation using the Phase 6.8 prompt, "
            "dataset, and generation settings. This is a rerun "
            "using the same evaluation pipeline, not an "
            "independent implementation."
        ),

        "results": results
    }

    with open(
        OUTPUT_PATH,
        "w",
        encoding="utf-8"
    ) as file:

        json.dump(
            final_results,
            file,
            indent=4,
            ensure_ascii=False
        )

    # --------------------------------------------------
    # REPORT
    # --------------------------------------------------

    print("\n" + "=" * 65)
    print("PHASE 6.14 REPRODUCIBILITY SUMMARY")
    print("=" * 65)

    print("\nORIGINAL PHASE 6.8")
    print(f"Accuracy : {original_accuracy}%")
    print(f"Correct : {original_correct}")
    print(f"Latency : {original_latency}s")

    print("\nREPRODUCED RUN")
    print(f"Accuracy : {rerun_accuracy_percent}%")
    print(f"Correct : {correct}")
    print(f"Wrong   : {wrong}")
    print(f"Skipped : {skipped}")
    print(f"Latency : {average_latency:.4f}s")

    print("\nPREDICTION CONSISTENCY")
    print(f"Common claims       : {len(common_ids)}")
    print(f"Matching predictions: {prediction_matches}")
    print(f"Differing results  : {len(prediction_differences)}")
    print(
        f"Agreement           : "
        f"{prediction_agreement * 100:.2f}%"
    )

    print("\nAccuracy difference:")
    print(f"{accuracy_difference:+.2f} percentage points")

    print("\nResults saved to:")
    print(OUTPUT_PATH)

    print("\nPHASE 6.14 RERUN COMPLETED")
    print("=" * 65)


# --------------------------------------------------
# RUN
# --------------------------------------------------

if __name__ == "__main__":
    run_reproducibility()
