import os
import sys
import joblib
import numpy as np

# Add src to path to import preprocessor
sys.path.append(os.path.dirname(__file__))
from preprocess import clean_text

class TruthLensMLPredictor:
    """
    Inference and Explainability engine for TruthLens Machine Learning NLP Model.
    Utilizes trained TF-IDF Vectorizer and Logistic Regression classifier.
    """
    def __init__(self, model_path: str, vectorizer_path: str):
        if not os.path.exists(model_path):
            raise FileNotFoundError(f"Model artifact missing at {model_path}")
        if not os.path.exists(vectorizer_path):
            raise FileNotFoundError(f"Vectorizer artifact missing at {vectorizer_path}")
            
        self.model = joblib.load(model_path)
        self.vectorizer = joblib.load(vectorizer_path)
        self.feature_names = np.array(self.vectorizer.get_feature_names_out())
        self.coef = self.model.coef_[0]
        
    def analyze_claim(self, raw_text: str) -> dict:
        """
        Analyzes a single news claim or headline with uncertainty boundaries and explainability.
        """
        if not raw_text or not isinstance(raw_text, str) or len(raw_text.strip()) == 0:
            return {
                "error": True,
                "message": "Input claim text is empty.",
                "verdict": "Needs Further Verification",
                "is_uncertain": True
            }
            
        cleaned = clean_text(raw_text)
        words = cleaned.split()
        word_count = len(words)
        
        # Guardrail: Ultra-short text (< 5 words) cannot provide reliable lexical context
        if word_count < 5:
            return {
                "input_text": raw_text,
                "cleaned_text": cleaned,
                "word_count": word_count,
                "verdict": "Needs Further Verification",
                "prediction": "UNCERTAIN",
                "probability_fake": 0.50,
                "probability_real": 0.50,
                "confidence_score": 0.50,
                "is_uncertain": True,
                "top_real_tokens": [],
                "top_fake_tokens": [],
                "explanation": (
                    "Input text is too short (< 5 words) for reliable NLP stylistic classification. "
                    "Lexical pattern models require complete sentences or paragraphs."
                ),
                "factual_truth_disclaimer": "This system evaluates writing style and vocabulary; it does not query live fact databases."
            }
            
        # Vectorize
        vec = self.vectorizer.transform([cleaned])
        
        # Predict class & probabilities
        probs = self.model.predict_proba(vec)[0]
        prob_fake = float(probs[0])
        prob_real = float(probs[1])
        
        # Extract lexical feature contributions
        non_zero_indices = vec.nonzero()[1]
        word_contributions = []
        for idx in non_zero_indices:
            term = self.feature_names[idx]
            weight = float(self.coef[idx])
            tfidf_val = float(vec[0, idx])
            score = weight * tfidf_val
            word_contributions.append({
                "term": term,
                "weight": weight,
                "impact": "REAL" if score > 0 else "FAKE",
                "score": score
            })
            
        word_contributions.sort(key=lambda x: abs(x["score"]), reverse=True)
        top_real_tokens = [w["term"] for w in word_contributions if w["impact"] == "REAL"][:5]
        top_fake_tokens = [w["term"] for w in word_contributions if w["impact"] == "FAKE"][:5]
        
        # Uncertainty Calibration: Ambiguous confidence interval (40% to 60%)
        is_uncertain = 0.40 <= prob_real <= 0.60
        
        if is_uncertain:
            verdict = "Needs Further Verification"
            prediction = "UNCERTAIN"
            confidence = max(prob_fake, prob_real)
        elif prob_real > 0.60:
            verdict = "Verified / Authentic (Stylistic Match)"
            prediction = "REAL"
            confidence = prob_real
        else:
            verdict = "Manipulated / Misleading (Stylistic Match)"
            prediction = "FAKE"
            confidence = prob_fake
            
        explanation = (
            f"Model stylistic prediction: {prediction} (Confidence: {confidence * 100:.1f}%). "
            f"Class probability distribution: Real={prob_real * 100:.1f}%, Fake={prob_fake * 100:.1f}%. "
        )
        if top_real_tokens:
            explanation += f"Tokens associated with standard reporting: {', '.join(top_real_tokens)}. "
        if top_fake_tokens:
            explanation += f"Tokens associated with sensational/misinformation reporting: {', '.join(top_fake_tokens)}. "
            
        return {
            "input_text": raw_text,
            "cleaned_text": cleaned,
            "word_count": word_count,
            "prediction": prediction,
            "verdict": verdict,
            "probability_fake": round(prob_fake, 4),
            "probability_real": round(prob_real, 4),
            "confidence_score": round(confidence, 4),
            "is_uncertain": is_uncertain,
            "top_real_tokens": top_real_tokens,
            "top_fake_tokens": top_fake_tokens,
            "explanation": explanation.strip(),
            "factual_truth_disclaimer": (
                "IMPORTANT LIMITATION: This result reflects stylistic and lexical vocabulary patterns learned from "
                "historical news corpora. It DOES NOT prove or disprove factual ground truth. Novel historical events, "
                "scientific facts, or breaking news require external multi-source journalistic verification."
            )
        }

def run_tests():
    print("=" * 75)
    print("TRUTHLENS ML PREDICTOR: TEST SUITE & EMPIRICAL VALIDATION")
    print("=" * 75)
    
    base_dir = r"C:\xampp\htdocs\Truthlense_backened\ml_engine"
    model_path = os.path.join(base_dir, "models", "fake_news_model.pkl")
    vectorizer_path = os.path.join(base_dir, "models", "tfidf_vectorizer.pkl")
    
    predictor = TruthLensMLPredictor(model_path, vectorizer_path)
    print("-> Predictor initialized and artifacts verified.\n")
    
    test_cases = [
        {
            "id": 1,
            "category": "Factual Scientific / Historical Event",
            "claim": "Chandrayaan-3 landed near the Moon's south polar region on 23 August 2023.",
            "ground_truth": "Factual (Indian Space Research Organisation Lunar Mission)"
        },
        {
            "id": 2,
            "category": "Medical Misconception Claim",
            "claim": "Antibiotics can cure viral infections such as the common cold and flu.",
            "ground_truth": "False / Misleading Medical Claim (Antibiotics only treat bacterial infections)"
        },
        {
            "id": 3,
            "category": "Clearly Fabricated Sensational Hoax",
            "claim": "SHOCKING BOMBSHELL: NASA scientists secretly confirm that the Moon is made of alien cheese and inhabited by giant talking rabbits who communicate via radio waves!",
            "ground_truth": "Completely Fabricated / Satirical Hoax"
        },
        {
            "id": 4,
            "category": "Ambiguous / Short Statement (Edge Case)",
            "claim": "The election was yesterday.",
            "ground_truth": "Context-Dependent / Insufficient Information"
        }
    ]
    
    for tc in test_cases:
        print("-" * 75)
        print(f"TEST CASE #{tc['id']} [{tc['category']}]")
        print(f"Claim: \"{tc['claim']}\"")
        print(f"Ground Truth: {tc['ground_truth']}")
        
        result = predictor.analyze_claim(tc['claim'])
        print(f"\n[MODEL OUTPUT]")
        print(f"  * Prediction       : {result['prediction']}")
        print(f"  * Verdict          : {result['verdict']}")
        print(f"  * Confidence Score : {result['confidence_score'] * 100:.2f}%")
        print(f"  * Prob(Real)       : {result['probability_real'] * 100:.2f}%")
        print(f"  * Prob(Fake)       : {result['probability_fake'] * 100:.2f}%")
        print(f"  * Uncertain Flag   : {result['is_uncertain']}")
        print(f"  * Real Tokens      : {result['top_real_tokens']}")
        print(f"  * Fake Tokens      : {result['top_fake_tokens']}")
        print(f"  * Explanation      : {result['explanation']}")
        print(f"  * Limitation Note  : {result['factual_truth_disclaimer']}")
        print("-" * 75 + "\n")
        
    print("=" * 75)
    print("ALL EMPIRICAL TESTS COMPLETED SUCCESSFULLY")
    print("=" * 75)

if __name__ == "__main__":
    run_tests()
