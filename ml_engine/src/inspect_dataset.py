import os
import pandas as pd
import numpy as np

dataset_path = r'C:\xampp\htdocs\Truthlense_backened\ml_engine\dataset\fake_or_real_news.csv'

print("=" * 70)
print("TRUTHLENS ML ENGINE: DATASET INSPECTION & VALIDATION")
print("=" * 70)

if not os.path.exists(dataset_path):
    print(f"Error: Dataset not found at {dataset_path}")
    exit(1)

df = pd.read_csv(dataset_path)

print(f"\n1. DATASET SHAPE & STRUCTURE:")
print(f"   - Total rows: {len(df):,}")
print(f"   - Total columns: {len(df.columns)}")
print(f"   - Column names: {list(df.columns)}")
print(f"   - Column data types:\n{df.dtypes}")

# Drop unnamed index column if present
unnamed_cols = [c for c in df.columns if 'unnamed' in c.lower()]
if unnamed_cols:
    print(f"   - Detected index column: {unnamed_cols}")

print(f"\n2. MISSING VALUES AUDIT:")
missing = df.isnull().sum()
for col, cnt in missing.items():
    pct = (cnt / len(df)) * 100
    print(f"   - {col}: {cnt:,} missing ({pct:.2f}%)")

print(f"\n3. DUPLICATES AUDIT:")
dup_full = df.duplicated().sum()
dup_text = df.duplicated(subset=['text']).sum()
dup_title = df.duplicated(subset=['title']).sum()
print(f"   - Exact full-row duplicates: {dup_full:,}")
print(f"   - Duplicate news text bodies: {dup_text:,}")
print(f"   - Duplicate titles: {dup_title:,}")

print(f"\n4. CLASS DISTRIBUTION & LABELS:")
label_col = 'label'
if label_col in df.columns:
    val_counts = df[label_col].value_counts(dropna=False)
    for label, count in val_counts.items():
        pct = (count / len(df)) * 100
        print(f"   - Class '{label}': {count:,} samples ({pct:.2f}%)")
    
    # Check balance
    counts = val_counts.values
    balance_ratio = min(counts) / max(counts)
    print(f"   - Class Balance Ratio: {balance_ratio:.4f} (1.0 = perfectly balanced)")

print(f"\n5. TEXT LENGTH & LEXICAL STATISTICS:")
if 'text' in df.columns:
    text_lengths = df['text'].fillna('').apply(lambda x: len(str(x).split()))
    print(f"   - Word count Min: {text_lengths.min():,}")
    print(f"   - Word count Max: {text_lengths.max():,}")
    print(f"   - Word count Mean: {text_lengths.mean():.1f}")
    print(f"   - Word count Median: {text_lengths.median():.1f}")
    empty_texts = (text_lengths == 0).sum()
    short_texts = (text_lengths < 15).sum()
    print(f"   - Empty text records (0 words): {empty_texts:,}")
    print(f"   - Very short text records (< 15 words): {short_texts:,}")

print(f"\n6. SAMPLE RECORDS:")
for label in df[label_col].dropna().unique()[:2]:
    sample = df[df[label_col] == label].iloc[0]
    print(f"\n   [Sample {label}]:")
    print(f"   Title: {sample.get('title', '')[:100]}...")
    print(f"   Text : {sample.get('text', '')[:150]}...")

print("\n" + "=" * 70)
print("DATASET VALIDATION COMPLETED SUCCESSFULLY")
print("=" * 70)

