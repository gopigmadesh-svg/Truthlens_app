# TRUTHLENS PHASE 6.3 – DATASET PREPARATION DOCUMENTATION

**Document ID:** `TL-DOC-2026-6.3.1`  
**Date:** November 5, 2026  
**Component:** TruthLens Local SLM Instruction Fine-Tuning Corpus  
**Target Model:** Qwen 2.5 1.5B Instruct (`Qwen/Qwen2.5-1.5B-Instruct`)  
**Storage Location:** `C:\xampp\htdocs\Truthlense_backened\ml_engine\slm_engine\dataset\`

---

## 1. Project Background & Fine-Tuning Objective

TruthLens is an end-to-end misinformation detection and fact-checking ecosystem comprising:
1. An **Android client application** (Jetpack Compose).
2. A **PHP backend API** on Apache/XAMPP (`ai_chat.php`).
3. An **offline Python ML engine** (TF-IDF + Logistic Regression on port 5000).
4. An **on-device/local Small Language Model (SLM) engine** (Qwen 2.5 1.5B on port 5001).

### Why Fine-Tune Qwen 2.5 1.5B Instruct?
While base instruction-tuned models perform adequately on generic conversational tasks, they exhibit critical limitations in specialized fact-checking:
- **Excessive Speculation:** Pretrained models frequently attempt to answer unverified breaking rumors rather than declaring epistemic uncertainty.
- **Vulnerability to Hallucinated Citations:** Without domain alignment, models invent non-existent web URLs and fictional journal papers.
- **Inconsistent Verdict Taxonomy:** Pretrained models mix subjective opinions with empirical fact-checks.
- **Limited Regional Tamil/Tanglish Literacy:** Mainstream models often fail to recognize regional Indian WhatsApp forward patterns (e.g., TANGEDCO power scams, Tamil medical hoaxes).

**Phase 6.3 Objective:** Create a high-quality, 1,500-example instruction dataset designed to fine-tune Qwen 2.5 1.5B via Parameter-Efficient Fine-Tuning (QLoRA) to specialize strictly in objective, evidence-grounded verification.

---

## 2. Dataset Schema & Prompt Formatting

The dataset follows the standard instruction-tuning schema compatible with Hugging Face `trl` (`SFTTrainer`) and Alpaca formats:

```json
{
  "id": "tl-0001",
  "category": "evidence_fact_checking",
  "instruction": "Evaluate the factual accuracy of this statement regarding Chandrayaan-3 lunar landing based on retrieved evidence.",
  "input": "Claim: \"India's Chandrayaan-3 successfully soft-landed near the lunar south pole on August 23, 2023.\"\nRetrieved Evidence: \"ISRO Mission Operations Dispatch & Nature Astronomy Review (Aug 2023): ISRO's Vikram lander executed an autonomous soft landing at 69.37°S, 32.35°E near the lunar south polar region at 18:04 IST, deploying the Pragyan rover for in-situ elemental analysis.\"",
  "output": "### Fact-Check Verdict: **Confirmed True**\n\n**Evidence Analysis:**\n- **Documented Finding:** ISRO Mission Operations Dispatch & Nature Astronomy Review (Aug 2023): ISRO's Vikram lander executed an autonomous soft landing at 69.37°S, 32.35°E near the lunar south polar region at 18:04 IST, deploying the Pragyan rover for in-situ elemental analysis.\n- **Detailed Reasoning:** The landing was broadcast globally in real time and verified by telemetry received by ISRO, NASA Deep Space Network, and ESA tracking stations.\n- **Source Grounding:** Grounded in ISRO & Nature Astronomy documentation.",
  "language": "en"
}
```

### Conversion to Qwen 2.5 ChatML Format
During QLoRA fine-tuning, records are mapped directly into Qwen's ChatML template:

```
<|im_start|>system
You are TruthLens AI, an objective, evidence-based fact-checking assistant. Evaluate claims strictly using verified empirical evidence. If evidence is insufficient, clearly state that the claim is unverified. Never fabricate sources or citations.<|im_end|>
<|im_start|>user
{instruction}

{input}<|im_end|>
<|im_start|>assistant
{output}<|im_end|>
```

---

## 3. Deep Dive: The 8 Curated Categories

### Category 1: Misinformation and Fake-News Concepts (190 examples)
- **Scope:** Defines and illustrates 24 fundamental concepts in cognitive psychology and information disorder: Misinformation, Disinformation, Malinformation, Confirmation Bias, Illusory Truth Effect, Echo Chambers, Filter Bubbles, Astroturfing, Sockpuppets, Cherry-Picking, False Equivalence, Circular Reporting, Clickbait, Cheapfakes, Deepfakes, Lateral Reading, SIFT Method, Coordinated Inauthentic Behavior, Rage-Baiting, and Pseudoscience.
- **Teaching Goal:** Equips the model to explain *why* false narratives spread, how algorithms amplify them, and how cognitive defense mechanisms (e.g., emotional pause, lateral reading) mitigate manipulation.

### Category 2: Evidence-Based Fact-Checking Responses (210 examples)
- **Scope:** Pairs claims with authentic retrieved evidence excerpts from accredited primary sources (NASA, ISRO, WHO, RBI, PIB, Nature, Reuters, AP).
- **Teaching Goal:** Enforces strict adherence to retrieved text. The model is trained to evaluate claims *only* against the provided evidence, highlight discrepancies, and declare an objective verdict (**Confirmed True**, **False / Fabricated**, or **Misleading / Exaggerated**).

### Category 3: Real, False, and Unverified Claim Handling (200 examples)
- **Scope:** Tri-state categorization across verified historic discoveries, debunked viral urban legends, and unconfirmed developing rumors.
- **Teaching Goal:** Teaches the model when to state **Confirmed Real**, **Proven False**, or **Unverified / Insufficient Evidence**. Prevents binary forced-choice errors on incomplete claims.

### Category 4: Health and Science Misinformation (200 examples)
- **Scope:** Debunks medical pseudoscience, including 5G electromagnetic radiation myths, vaccine safety, alkaline water cancer cures, boiled garlic remedies, microwave radiation fears, sunscreen myths, homeopathic rabies claims, and antibiotic misuse.
- **Teaching Goal:** Imparts biomedical literacy, emphasizes the standard of double-blind randomized clinical trials (RCTs), and trains the model to consistently urge consultation with licensed physicians for medical decisions.

### Category 5: Technology and AI-Related Misinformation (190 examples)
- **Scope:** Covers generative AI voice cloning scams, AI hallucinations, manipulated screenshots, AnyDesk remote-access KYC fraud, C2PA digital provenance standards, SIM-swap attacks, public Wi-Fi packet sniffing, and algorithmic recommendation bias.
- **Teaching Goal:** Prepares the assistant to advise users on modern digital forensics, cybersecurity defenses, OTP protection, and reverse-image search workflows.

### Category 6: Source Credibility and Media Bias Explanations (180 examples)
- **Scope:** Explains publisher tier hierarchies (Tier 1 Wire Services down to Tier 4 Blogs), the IFCN code of principles, distinguishing opinion pieces from news reporting, journalist byline accountability, and wire syndication deduplication.
- **Teaching Goal:** Helps users evaluate *who* is reporting news, understand commercial clickbait incentives, and recognize conflict of interest disclosures.

### Category 7: TruthLens Application Usage and Feature Assistance (180 examples)
- **Scope:** Guides users through TruthLens features: Trust Score calculation (0–100 scale), Scan News NLP pipeline, Scan URL HTML parsing, AI Assistant verification focus modes (Fact-Checking, Source & Bias, Deep Evidence), USB port-forwarding (`adb reverse`), and Wi-Fi LAN direct IP setup (`172.23.49.195`).
- **Teaching Goal:** Functions as an intelligent in-app support agent, explaining TruthLens mechanics accurately and troubleshooting local network configurations.

### Category 8: Uncertainty Handling and Responsible AI Responses (150 examples)
- **Scope:** Explores epistemic humility, breaking emergencies with conflicting eyewitness numbers, speculative financial market forecasts, unfalsifiable supernatural claims, ambiguous personal identities in viral videos, and normative public policy judgments.
- **Teaching Goal:** Explicitly trains the model to state **"Insufficient Evidence"** or **"Developing Story"** rather than hallucinating details, preventing defamation and irresponsible declarations during crises.

---

## 4. Multi-Lingual Strategy (Tamil / Tanglish)

South Indian social media ecosystems circulate high volumes of misinformation in regional languages and script-transliterated Tanglish (Tamil written in Latin script).

- **Representation:** 151 examples (10.1% of the corpus) specifically address Tamil regional scams (TANGEDCO power bill fraud, fake government welfare schemes), medical WhatsApp forwards (Nilavembu kashayam, snakebite myths), and educational guides in natural conversational Tanglish.
- **Design:** Instructions match how real users type on smartphones (`"WhatsApp-la oru forward varudhu, idhu unmaiya?"`), and outputs provide authoritative Tamil explanations with structured bullet points.

---

## 5. Strict Ethical & Anti-Hallucination Guardrails

1. **Zero Invented Citations:** All scientific and institutional evidence is drawn from historical records of NASA, ISRO, WHO, RBI, PIB, and accredited peer-reviewed journals. No fictional URLs or imaginary studies were generated.
2. **Explicit Uncertainty Enforcement:** Over 150 examples demonstrate that saying "There is insufficient verified evidence to confirm this claim" is the correct, trustworthy response.
3. **No Unsupported True/False Stamps:** Every verdict is accompanied by a documentary reasoning trail.
4. **Zero Data Leakage:** Strict hash-based verification guarantees that no instruction in the validation or test splits appeared in the training partition.

---

## 6. Directory Structure & File Manifest

All generated dataset files reside in:
`C:\xampp\htdocs\Truthlense_backened\ml_engine\slm_engine\dataset\`

```
dataset/
├── truthlens_training_dataset.jsonl   (1,500 items, Master Corpus - 1.38 MB)
├── truthlens_train.jsonl              (1,200 items, Training Split 80% - 1.11 MB)
├── truthlens_val.jsonl                (150 items, Validation Split 10% - 136 KB)
├── truthlens_test.jsonl               (150 items, Testing Split 10% - 138 KB)
├── dataset_validation_report.md       (Official Validation Audit Report)
├── dataset_preparation_doc.md         (This Documentation)
└── truthlens_qlora_finetune.ipynb     (Google Colab QLoRA Fine-Tuning Notebook)
```

