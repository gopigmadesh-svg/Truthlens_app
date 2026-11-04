import os
import json
import time
from datetime import datetime
import pandas as pd
import numpy as np
import joblib

from sklearn.model_selection import train_test_split
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import (
    accuracy_score,
    precision_score,
    recall_score,
    f1_score,
    confusion_matrix,
    classification_report
)

def run_training():
    print("=" * 75)
    print("TRUTHLENS ML PIPELINE: TF-IDF + LOGISTIC REGRESSION TRAINING")
    print("=" * 75)
    
    start_time = time.time()
    
    # 1. Paths configuration
    base_dir = r"C:\xampp\htdocs\Truthlense_backened\ml_engine"
    dataset_path = os.path.join(base_dir, "dataset", "cleaned_news.csv")
    models_dir = os.path.join(base_dir, "models")
    reports_dir = os.path.join(base_dir, "reports")
    
    os.makedirs(models_dir, exist_ok=True)
    os.makedirs(reports_dir, exist_ok=True)
    
    model_save_path = os.path.join(models_dir, "fake_news_model.pkl")
    vectorizer_save_path = os.path.join(models_dir, "tfidf_vectorizer.pkl")
    metadata_save_path = os.path.join(models_dir, "model_metadata.json")
    
    eval_json_path = os.path.join(reports_dir, "evaluation_report.json")
    class_report_path = os.path.join(reports_dir, "classification_report.txt")
    conf_matrix_path = os.path.join(reports_dir, "confusion_matrix.txt")
    
    # 2. Load dataset
    print(f"\n1. Loading preprocessed dataset from: {dataset_path}")
    if not os.path.exists(dataset_path):
        raise FileNotFoundError(f"Cleaned dataset not found at: {dataset_path}")
        
    df = pd.read_csv(dataset_path)
    print(f"   - Total loaded records: {len(df):,}")
    
    # Ensure no NaN in cleaned_text or target
    df = df.dropna(subset=['cleaned_text', 'target'])
    X = df['cleaned_text'].astype(str)
    y = df['target'].astype(int)
    
    total_samples = len(df)
    fake_samples = int((y == 0).sum())
    real_samples = int((y == 1).sum())
    print(f"   - Class 0 (FAKE): {fake_samples:,} ({fake_samples / total_samples * 100:.2f}%)")
    print(f"   - Class 1 (REAL): {real_samples:,} ({real_samples / total_samples * 100:.2f}%)")
    
    # 3. Stratified 80/20 train-test split
    print("\n2. Executing Stratified 80/20 Train-Test Split (random_state=42)...")
    X_train, X_test, y_train, y_test = train_test_split(
        X, y,
        test_size=0.20,
        random_state=42,
        stratify=y
    )
    print(f"   - Training set size: {len(X_train):,} samples (80%)")
    print(f"     * Train FAKE (0): {(y_train == 0).sum():,} | Train REAL (1): {(y_train == 1).sum():,}")
    print(f"   - Testing set size : {len(X_test):,} samples (20%)")
    print(f"     * Test FAKE (0) : {(y_test == 0).sum():,} | Test REAL (1) : {(y_test == 1).sum():,}")
    
    # 4. TF-IDF Vectorizer (fit ONLY on training data to prevent data leakage)
    print("\n3. Fitting TF-IDF Vectorizer strictly on X_train (Data Leakage Prevention)...")
    vectorizer = TfidfVectorizer(
        max_features=50000,
        ngram_range=(1, 2),
        stop_words='english',
        sublinear_tf=True
    )
    X_train_vec = vectorizer.fit_transform(X_train)
    X_test_vec = vectorizer.transform(X_test)
    
    vocab_size = len(vectorizer.vocabulary_)
    print(f"   - TF-IDF vocabulary size: {vocab_size:,} features")
    print(f"   - X_train_vec matrix shape: {X_train_vec.shape}")
    print(f"   - X_test_vec matrix shape : {X_test_vec.shape}")
    
    # 5. Train Logistic Regression Classifier
    print("\n4. Training Logistic Regression Classifier (C=1.0, solver='lbfgs', max_iter=1000)...")
    clf = LogisticRegression(
        C=1.0,
        max_iter=1000,
        solver='lbfgs',
        class_weight='balanced',
        random_state=42
    )
    clf.fit(X_train_vec, y_train)
    print("   - Classifier training completed successfully.")
    
    # 6. Model Evaluation on Held-out Test Set
    print("\n5. Evaluating Model on Held-out 20% Test Set (Zero Leakage)...")
    y_pred = clf.predict(X_test_vec)
    y_pred_proba = clf.predict_proba(X_test_vec)[:, 1]
    
    acc = float(accuracy_score(y_test, y_pred))
    prec_macro = float(precision_score(y_test, y_pred, average='macro'))
    rec_macro = float(recall_score(y_test, y_pred, average='macro'))
    f1_macro = float(f1_score(y_test, y_pred, average='macro'))
    
    prec_weighted = float(precision_score(y_test, y_pred, average='weighted'))
    rec_weighted = float(recall_score(y_test, y_pred, average='weighted'))
    f1_weighted = float(f1_score(y_test, y_pred, average='weighted'))
    
    # Per-class metrics
    prec_fake = float(precision_score(y_test, y_pred, pos_label=0))
    rec_fake = float(recall_score(y_test, y_pred, pos_label=0))
    f1_fake = float(f1_score(y_test, y_pred, pos_label=0))
    
    prec_real = float(precision_score(y_test, y_pred, pos_label=1))
    rec_real = float(recall_score(y_test, y_pred, pos_label=1))
    f1_real = float(f1_score(y_test, y_pred, pos_label=1))
    
    cm = confusion_matrix(y_test, y_pred)
    tn, fp, fn, tp = cm.ravel()
    
    print(f"\n   [METRIC SUMMARY]")
    print(f"   - Accuracy         : {acc:.4f} ({acc * 100:.2f}%)")
    print(f"   - F1-Score (Macro) : {f1_macro:.4f} ({f1_macro * 100:.2f}%)")
    print(f"   - Precision (Macro): {prec_macro:.4f} ({prec_macro * 100:.2f}%)")
    print(f"   - Recall (Macro)   : {rec_macro:.4f} ({rec_macro * 100:.2f}%)")
    print(f"   - F1-Score (Weight): {f1_weighted:.4f} ({f1_weighted * 100:.2f}%)")
    print(f"\n   [PER-CLASS BREAKDOWN]")
    print(f"   - Class 0 (FAKE) - Precision: {prec_fake:.4f} | Recall: {rec_fake:.4f} | F1: {f1_fake:.4f}")
    print(f"   - Class 1 (REAL) - Precision: {prec_real:.4f} | Recall: {rec_real:.4f} | F1: {f1_real:.4f}")
    print(f"\n   [CONFUSION MATRIX]")
    print(f"   - True Negatives  (Actual FAKE, Predicted FAKE): {tn:,}")
    print(f"   - False Positives (Actual FAKE, Predicted REAL): {fp:,}")
    print(f"   - False Negatives (Actual REAL, Predicted FAKE): {fn:,}")
    print(f"   - True Positives  (Actual REAL, Predicted REAL): {tp:,}")
    
    cls_report = classification_report(y_test, y_pred, target_names=['FAKE', 'REAL'], digits=4)
    print(f"\n[CLASSIFICATION REPORT]\n{cls_report}")
    
    # 7. Extract Top Linguistic Feature Associations
    feature_names = np.array(vectorizer.get_feature_names_out())
    coef = clf.coef_[0]
    top_fake_indices = np.argsort(coef)[:20]
    top_real_indices = np.argsort(coef)[-20:][::-1]
    
    top_fake_words = [(feature_names[i], float(coef[i])) for i in top_fake_indices]
    top_real_words = [(feature_names[i], float(coef[i])) for i in top_real_indices]
    
    print("\n   [TOP LINGUISTIC PATTERNS]")
    print("   - Indicative of FAKE style :", [w for w, _ in top_fake_words[:10]])
    print("   - Indicative of REAL style :", [w for w, _ in top_real_words[:10]])
    
    # 8. Save Artifacts (.pkl and .json)
    print("\n6. Saving Model Artifacts to models/ and reports/...")
    joblib.dump(clf, model_save_path)
    joblib.dump(vectorizer, vectorizer_save_path)
    print(f"   - Saved Classifier: {model_save_path}")
    print(f"   - Saved Vectorizer: {vectorizer_save_path}")
    
    metadata = {
        "project": "TruthLens Misinformation Checker",
        "model_type": "Logistic Regression + TF-IDF",
        "created_at": datetime.now().isoformat(),
        "random_state": 42,
        "dataset": {
            "source": "cleaned_news.csv",
            "total_samples": total_samples,
            "train_samples": len(X_train),
            "test_samples": len(X_test),
            "class_distribution": {"FAKE (0)": fake_samples, "REAL (1)": real_samples}
        },
        "hyperparameters": {
            "C": 1.0,
            "solver": "lbfgs",
            "max_iter": 1000,
            "class_weight": "balanced",
            "ngram_range": [1, 2],
            "max_features": 50000,
            "sublinear_tf": True
        },
        "evaluation_metrics": {
            "accuracy": acc,
            "precision_macro": prec_macro,
            "recall_macro": rec_macro,
            "f1_score_macro": f1_macro,
            "precision_weighted": prec_weighted,
            "recall_weighted": rec_weighted,
            "f1_score_weighted": f1_weighted,
            "per_class": {
                "FAKE": {"precision": prec_fake, "recall": rec_fake, "f1_score": f1_fake, "support": int(tn + fp)},
                "REAL": {"precision": prec_real, "recall": rec_real, "f1_score": f1_real, "support": int(fn + tp)}
            },
            "confusion_matrix": {
                "true_negative": int(tn),
                "false_positive": int(fp),
                "false_negative": int(fn),
                "true_positive": int(tp)
            }
        },
        "top_features": {
            "fake_indicators": top_fake_words,
            "real_indicators": top_real_words
        },
        "limitations_and_disclaimer": (
            "This model classifies text based on stylistic, lexical, and reporting vocabulary patterns learned from historical "
            "news datasets. It does NOT possess real-time factual ground truth verification or live search capabilities. Predictions "
            "must be treated as linguistic pattern assessments rather than definitive claims of factual truth."
        )
    }
    
    with open(metadata_save_path, "w", encoding="utf-8") as f:
        json.dump(metadata, f, indent=4)
    print(f"   - Saved Metadata: {metadata_save_path}")
    
    with open(eval_json_path, "w", encoding="utf-8") as f:
        json.dump(metadata["evaluation_metrics"], f, indent=4)
        
    with open(class_report_path, "w", encoding="utf-8") as f:
        f.write(cls_report)
        
    with open(conf_matrix_path, "w", encoding="utf-8") as f:
        f.write(f"CONFUSION MATRIX (Test Set N={len(X_test)}):\n")
        f.write(f"TN (Actual Fake -> Pred Fake): {tn}\n")
        f.write(f"FP (Actual Fake -> Pred Real): {fp}\n")
        f.write(f"FN (Actual Real -> Pred Fake): {fn}\n")
        f.write(f"TP (Actual Real -> Pred Real): {tp}\n\n")
        f.write(f"Accuracy: {acc * 100:.2f}%\n")
        f.write(f"F1-Score: {f1_macro * 100:.2f}%\n")
        
    print(f"   - Saved Evaluation Reports: {reports_dir}")
    
    # 9. Model Verification Check
    print("\n7. Verifying artifact integrity by reloading from disk...")
    loaded_clf = joblib.load(model_save_path)
    loaded_vec = joblib.load(vectorizer_save_path)
    test_sample = ["Breaking official statement from government health authorities."]
    test_vec = loaded_vec.transform(test_sample)
    test_pred = loaded_clf.predict(test_vec)
    test_proba = loaded_clf.predict_proba(test_vec)
    print(f"   - Verification sample prediction: {test_pred[0]} (Proba: {test_proba[0]})")
    print("   - Artifact loading test PASSED.")
    
    total_time = time.time() - start_time
    print("\n" + "=" * 75)
    print(f"TRAINING PIPELINE FINISHED SUCCESSFULLY IN {total_time:.2f}s")
    print("=" * 75)

if __name__ == "__main__":
    run_training()

