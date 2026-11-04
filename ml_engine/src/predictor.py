import os
import sys
import numpy as np
import joblib

# Import text cleaner from preprocess
sys.path.append(os.path.dirname(__file__))
from preprocess import clean_text

class TruthLensPredictor:
    """
    Central Inference Engine for TruthLens NLP Fake News Detection.
    Shared by both Flask REST API and CLI fallback to guarantee 100% identical outputs.
    """
    def __init__(self, model_path: str, vectorizer_path: str):
        if not os.path.exists(model_path):
            raise FileNotFoundError(f"Model file not found: {model_path}")
        if not os.path.exists(vectorizer_path):
            raise FileNotFoundError(f"Vectorizer file not found: {vectorizer_path}")
            
        self.model = joblib.load(model_path)
        self.vectorizer = joblib.load(vectorizer_path)
        self.feature_names = np.array(self.vectorizer.get_feature_names_out())
        self.coef = self.model.coef_[0]

    def predict(self, raw_text: str, bridge_name: str = "local") -> dict:
        """
        Executes text normalization, TF-IDF vectorization, Logistic Regression inference,
        and linguistic token explainability.
        """
        if raw_text is None or not isinstance(raw_text, str) or len(raw_text.strip()) == 0:
            return {
                "success": False,
                "error": "Empty or invalid input text.",
                "prediction": "UNCERTAIN",
                "verdict_style": "Needs Further Verification",
                "probability_real": 0.5,
                "probability_fake": 0.5,
                "confidence_score": 0.5,
                "is_uncertain": True,
                "word_count": 0,
                "top_real_tokens": [],
                "top_fake_tokens": [],
                "explanation": "No text content was provided for ML stylistic evaluation.",
                "bridge": bridge_name
            }

        cleaned = clean_text(raw_text)
        words = cleaned.split()
        word_count = len(words)

        # Guardrail: Ultra-short text (< 5 words) cannot provide reliable lexical context
        if word_count < 5:
            return {
                "success": True,
                "prediction": "UNCERTAIN",
                "verdict_style": "Needs Further Verification",
                "probability_real": 0.5,
                "probability_fake": 0.5,
                "confidence_score": 0.5,
                "is_uncertain": True,
                "word_count": word_count,
                "top_real_tokens": [],
                "top_fake_tokens": [],
                "explanation": (
                    f"Input text is too short ({word_count} words) for reliable lexical/stylistic classification. "
                    "Lexical pattern models require at least 5 words to evaluate stylistic reporting patterns."
                ),
                "bridge": bridge_name
            }

        # Vectorize
        vec = self.vectorizer.transform([cleaned])

        # Predict class & probabilities
        probs = self.model.predict_proba(vec)[0]
        prob_fake = float(probs[0])
        prob_real = float(probs[1])

        # Extract top contributing tokens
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

        # Uncertainty threshold: Ambiguous probability range (42% to 58%)
        is_uncertain = 0.42 <= prob_real <= 0.58

        if is_uncertain:
            prediction = "UNCERTAIN"
            verdict_style = "Needs Further Verification"
            confidence = round(max(prob_fake, prob_real), 4)
        elif prob_real > 0.58:
            prediction = "REAL"
            verdict_style = "Authentic / Standard News Style"
            confidence = round(prob_real, 4)
        else:
            prediction = "FAKE"
            verdict_style = "Sensational / Misinformation Style"
            confidence = round(prob_fake, 4)

        explanation = (
            f"ML linguistic stylistic classification: {prediction} (Confidence: {round(confidence * 100, 1)}%). "
            f"Stylistic probability distribution: Real={round(prob_real * 100, 1)}%, Fake={round(prob_fake * 100, 1)}%. "
        )
        if top_real_tokens:
            explanation += f"Tokens associated with standard reporting: {', '.join(top_real_tokens)}. "
        if top_fake_tokens:
            explanation += f"Tokens associated with sensational/misinformation reporting: {', '.join(top_fake_tokens)}. "

        return {
            "success": True,
            "prediction": prediction,
            "verdict_style": verdict_style,
            "probability_real": round(prob_real, 4),
            "probability_fake": round(prob_fake, 4),
            "confidence_score": confidence,
            "is_uncertain": is_uncertain,
            "word_count": word_count,
            "top_real_tokens": top_real_tokens,
            "top_fake_tokens": top_fake_tokens,
            "explanation": explanation.strip(),
            "bridge": bridge_name
        }

