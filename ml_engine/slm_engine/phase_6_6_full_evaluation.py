
import os
import sys
import json
import time
import re
import psutil
from collections import Counter

# --------------------------------------------------
# PATH SETUP
# --------------------------------------------------

sys.path.insert(
    0,
    os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
)

from slm_predictor import TruthLensSlmPredictor

# --------------------------------------------------
# PHASE 6.6 - FULL DATASET EVALUATION
# --------------------------------------------------

print("=" * 65)
print("TRUTHLENS PHASE 6.6 - FULL DATASET EVALUATION")
print("=" * 65)

DATASET_PATH = r"C:\xampp\htdocs\Truthlense_backened\ml_engine\slm_engine\dataset\truthlens_unseen_eval.jsonl"

if not os.path.exists(DATASET_PATH):
    print("Dataset file not found!")
    print(DATASET_PATH)
    sys.exit()

print("Dataset found successfully!")

# --------------------------------------------------
# LOAD DATASET
# --------------------------------------------------

with open(DATASET_PATH, "r", encoding="utf-8") as file:
    dataset = [
        json.loads(line)
        for line in file
        if line.strip()
    ]

print("Total dataset records:", len(dataset))

# --------------------------------------------------
# LABEL AUDIT
# --------------------------------------------------

def extract_expected_label(output):

    text = output.upper()

    if "CONFIRMED TRUE" in text or "CONFIRMED REAL" in text:
        return "TRUE"

    elif "FALSE & MEDICALLY RISKY" in text:
        return "FALSE"

    elif "UNVERIFIED" in text or "UNCONFIRMED" in text:
        return "UNVERIFIED"

    elif "MISLEADING" in text:
        return "MISLEADING"

    elif "FALSE" in text:
        return "FALSE"

    return "UNKNOWN"


label_distribution = Counter(
    extract_expected_label(item.get("output", ""))
    for item in dataset
)

print("\nDataset Label Distribution")
print("-" * 45)

for label, count in label_distribution.items():
    print(f"{label}: {count}")

# --------------------------------------------------
# MODEL INITIALIZATION
# --------------------------------------------------

print("\nInitializing TruthLens SLM...")

process = psutil.Process(os.getpid())

ram_before = process.memory_info().rss / (1024 * 1024)

model_start = time.time()

engine = TruthLensSlmPredictor()

model_load_time = time.time() - model_start

ram_after_load = process.memory_info().rss / (1024 * 1024)

print("Model loaded successfully!")
print(f"Model load time: {model_load_time:.2f} seconds")
print(f"RAM before loading: {ram_before:.2f} MB")
print(f"RAM after loading: {ram_after_load:.2f} MB")

# --------------------------------------------------
# CLAIM CLASSIFICATION
# --------------------------------------------------

def classify_claim(claim_text):

    prompt = f"""
Classify the claim into exactly ONE of these four labels.

TRUE:
The claim is factually supported and accurate.

FALSE:
The claim is factually incorrect or contradicted by reliable scientific evidence.

MISLEADING:
The claim contains some truth but creates a false impression
through missing context, exaggeration, or distortion.

UNVERIFIED:
There is insufficient reliable evidence to determine whether
the claim is true or false.

Claim: {claim_text}

Return exactly one label:
TRUE, FALSE, MISLEADING, or UNVERIFIED.

Label:
"""

    start_time = time.time()

    response = engine.generate_chat_response(
        prompt=prompt,
        max_tokens=10,
        temperature=0.0
    )

    latency = time.time() - start_time

    reply = response.get("reply", "").strip().upper()

    match = re.search(
        r"\b(TRUE|FALSE|MISLEADING|UNVERIFIED)\b",
        reply
    )

    if match:
        predicted = match.group(1)
    else:
        predicted = "INVALID"

    return predicted, reply, latency

# --------------------------------------------------
# MAIN EVALUATION LOOP
# --------------------------------------------------

results = []

correct = 0
total = len(dataset)

print("\nStarting Full Dataset Evaluation...")
print("-" * 65)

evaluation_start = time.time()

for index, item in enumerate(dataset, start=1):

    claim_text = item.get("instruction", "")

    if item.get("input"):
        claim_text += "\n" + item["input"]

    expected_output = item.get("output", "")
    expected = extract_expected_label(expected_output)

    predicted, reply, latency = classify_claim(claim_text)

    is_correct = expected == predicted

    if is_correct:
        correct += 1

    results.append({
        "id": item.get("id", index),
        "expected": expected,
        "predicted": predicted,
        "correct": is_correct,
        "latency": latency,
        "response": reply
    })

    print(f"\nClaim {index}/{total}")
    print(f"Expected   : {expected}")
    print(f"Predicted : {predicted}")
    print(f"Result    : {'CORRECT' if is_correct else 'WRONG'}")
    print(f"Latency   : {latency:.2f}s")

# --------------------------------------------------
# EVALUATION SUMMARY
# --------------------------------------------------

total_time = time.time() - evaluation_start

accuracy = (correct / total) * 100 if total > 0 else 0

avg_latency = (
    sum(item["latency"] for item in results) / len(results)
    if results else 0
)

wrong = total - correct

print("\n" + "=" * 65)
print("PHASE 6.6 - EVALUATION SUMMARY")
print("=" * 65)

print(f"Total Claims       : {total}")
print(f"Correct           : {correct}")
print(f"Wrong             : {wrong}")
print(f"Accuracy          : {accuracy:.2f}%")
print(f"Average Latency    : {avg_latency:.4f} seconds")
print(f"Total Eval Time   : {total_time:.2f} seconds")
print(f"Model Load Time   : {model_load_time:.2f} seconds")
print(f"RAM Before Load   : {ram_before:.2f} MB")
print(f"RAM After Load   : {ram_after_load:.2f} MB")

# --------------------------------------------------
# SAVE EVALUATION RESULTS
# --------------------------------------------------

output_path = os.path.join(
    os.path.dirname(os.path.abspath(__file__)),
    "phase_6_6_results.json"
)

report = {
    "phase": "6.6",
    "total_claims": total,
    "correct": correct,
    "wrong": wrong,
    "accuracy": round(accuracy, 2),
    "average_latency": round(avg_latency, 4),
    "total_evaluation_time": round(total_time, 2),
    "model_load_time": round(model_load_time, 2),
    "ram_before_load_mb": round(ram_before, 2),
    "ram_after_load_mb": round(ram_after_load, 2),
    "label_distribution": dict(label_distribution),
    "results": results
}

with open(output_path, "w", encoding="utf-8") as file:
    json.dump(report, file, indent=4, ensure_ascii=False)

print("\nResults saved successfully!")
print("File:", output_path)

print("\n" + "=" * 65)
print("PHASE 6.6 EVALUATION COMPLETED")
print("=" * 65)
