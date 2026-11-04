import os
import re
import pandas as pd
import numpy as np

def clean_text(text: str) -> str:
    """
    Standard text normalization pipeline for fake news NLP classification.
    - Lowercase conversion
    - HTML tag removal
    - URL and email removal
    - Non-alphanumeric punctuation stripping
    - Whitespace normalization
    """
    if not isinstance(text, str):
        return ""
    
    # 1. Lowercase
    text = text.lower()
    
    # 2. Remove HTML tags
    text = re.sub(r'<[^>]+>', ' ', text)
    
    # 3. Remove URLs
    text = re.sub(r'https?://\S+|www\.\S+', ' ', text)
    
    # 4. Remove Email addresses
    text = re.sub(r'\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Z|a-z]{2,}\b', ' ', text)
    
    # 5. Remove special characters and numbers (preserve alphabetic words and standard spacing)
    text = re.sub(r'[^a-zA-Z\s]', ' ', text)
    
    # 6. Normalize whitespace
    text = re.sub(r'\s+', ' ', text).strip()
    
    return text

def prepare_dataset(raw_csv_path: str, output_csv_path: str):
    print("=" * 70)
    print("TRUTHLENS ML ENGINE: DATASET PREPROCESSING & CLEANING")
    print("=" * 70)
    
    if not os.path.exists(raw_csv_path):
        raise FileNotFoundError(f"Raw dataset not found at: {raw_csv_path}")
        
    df = pd.read_csv(raw_csv_path)
    initial_count = len(df)
    print(f"\n1. Loaded raw dataset: {initial_count:,} records.")
    
    # 1. Standardize columns
    title_col = 'title' if 'title' in df.columns else None
    text_col = 'text' if 'text' in df.columns else None
    label_col = 'label' if 'label' in df.columns else None
    
    if not text_col or not label_col:
        raise ValueError(f"Required columns (text, label) not found. Present: {list(df.columns)}")
        
    # 2. Handle missing values
    df[title_col] = df[title_col].fillna('')
    df[text_col] = df[text_col].fillna('')
    df = df.dropna(subset=[label_col])
    
    # Standardize labels: FAKE -> 0, REAL -> 1
    label_map = {'FAKE': 0, 'REAL': 1, 'fake': 0, 'real': 1, 0: 0, 1: 1}
    df['target'] = df[label_col].map(label_map)
    df = df.dropna(subset=['target'])
    df['target'] = df['target'].astype(int)
    
    # 3. Combine Title + Text for full content representation
    print("\n2. Creating combined text feature (Title + Content)...")
    df['combined_text'] = df[title_col].astype(str) + " " + df[text_col].astype(str)
    
    # 4. Clean text
    print("3. Executing text cleaning pipeline (HTML, URLs, regex normalization)...")
    df['cleaned_text'] = df['combined_text'].apply(clean_text)
    
    # 5. Remove empty and ultra-short texts (< 10 words cannot provide lexical patterns)
    df['word_count'] = df['cleaned_text'].apply(lambda x: len(x.split()))
    min_words = 10
    dropped_short = (df['word_count'] < min_words).sum()
    df = df[df['word_count'] >= min_words].copy()
    print(f"   - Removed {dropped_short:,} records with fewer than {min_words} words.")
    
    # 6. Deduplicate on cleaned text to prevent data leakage between train/test
    duplicates_before = df.duplicated(subset=['cleaned_text']).sum()
    df = df.drop_duplicates(subset=['cleaned_text']).reset_index(drop=True)
    print(f"   - Removed {duplicates_before:,} duplicate articles to prevent train/test leakage.")
    
    # 7. Summary
    final_count = len(df)
    retention_pct = (final_count / initial_count) * 100
    print(f"\n4. Final Cleaned Dataset:")
    print(f"   - Total Cleaned Records: {final_count:,} ({retention_pct:.1f}% retained)")
    
    counts = df['target'].value_counts()
    real_count = counts.get(1, 0)
    fake_count = counts.get(0, 0)
    print(f"   - REAL (Class 1): {real_count:,} ({real_count / final_count * 100:.2f}%)")
    print(f"   - FAKE (Class 0): {fake_count:,} ({fake_count / final_count * 100:.2f}%)")
    print(f"   - Balance Ratio : {min(real_count, fake_count) / max(real_count, fake_count):.4f}")
    
    # 8. Save cleaned dataset
    os.makedirs(os.path.dirname(output_csv_path), exist_ok=True)
    df[['title', 'text', 'cleaned_text', 'target', 'word_count']].to_csv(output_csv_path, index=False)
    print(f"\n5. Saved cleaned dataset to: {output_csv_path}")
    print("=" * 70)
    print("PREPROCESSING COMPLETED SUCCESSFULLY")
    print("=" * 70)
    return df

if __name__ == "__main__":
    raw_path = r'C:\xampp\htdocs\Truthlense_backened\ml_engine\dataset\fake_or_real_news.csv'
    clean_path = r'C:\xampp\htdocs\Truthlense_backened\ml_engine\dataset\cleaned_news.csv'
    prepare_dataset(raw_path, clean_path)

