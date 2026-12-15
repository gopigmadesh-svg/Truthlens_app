import json
import re
from typing import Any, Dict, List, Optional, Tuple


TIER1_DOMAINS = {
    "isro.gov.in", "nasa.gov", "who.int", "cdc.gov", "fda.gov", "nih.gov",
    "noaa.gov", "usgs.gov", "medlineplus.gov", "federalreserve.gov",
    "europarl.europa.eu", "digital-strategy.ec.europa.eu", "un.org",
    "unesco.org", "nato.int", "esa.int", "wmo.int", "ipcc.ch", "iaea.org",
    "oecd.org", "worldbank.org", "imf.org", "icj-cij.org", "fifa.com",
    "olympics.com", "uefa.com", "icc-cricket.com", "archives.gov",
    "pib.gov.in", "india.gov.in", "whitehouse.gov", "supremecourt.gov"
}
TIER1_SUFFIXES = (".gov", ".mil", ".gov.in", ".gov.uk", ".gov.au", ".gov.ca", ".int", ".europa.eu")
TIER2_ACADEMIC_SUFFIXES = (".edu", ".ac.uk", ".edu.au")
TIER2_FACTCHECK_DOMAINS = {
    "factcheck.org", "politifact.com", "factcheck.afp.com", "snopes.com",
    "fullfact.org", "leadstories.com", "checkyourfact.com", "boomlive.in", "altnews.in"
}
TIER3_NEWS_DOMAINS = {
    "reuters.com", "apnews.com", "ap.org", "afp.com", "bbc.com", "bbc.co.uk",
    "history.com", "britannica.com", "theguardian.com", "dw.com", "france24.com",
    "euronews.com", "nytimes.com", "washingtonpost.com", "wsj.com", "ft.com",
    "bloomberg.com", "forbes.com", "cnbc.com", "cbsnews.com", "nbcnews.com",
    "abcnews.go.com", "abcnews.com", "abc.net.au", "cbc.ca", "nature.com",
    "scientificamerican.com", "science.org", "thelancet.com", "nejm.org",
    "jamanetwork.com", "bmj.com", "cell.com", "pnas.org", "phys.org",
    "newscientist.com", "quantamagazine.org", "smithsonianmag.com", "doi.org",
    "space.com", "techcrunch.com", "theverge.com", "time.com", "cnn.com",
    "npr.org", "pbs.org", "nationalgeographic.com", "axios.com", "politico.com",
    "independent.co.uk", "usatoday.com", "economist.com", "thehindu.com",
    "indianexpress.com", "ndtv.com", "hindustantimes.com", "livemint.com",
    "timesofindia.indiatimes.com", "arstechnica.com", "aljazeera.com",
    "straitstimes.com", "channelnewsasia.com", "livescience.com",
    "sciencedaily.com", "mayoclinic.org", "hopkinsmedicine.org",
    "clevelandclinic.org", "heart.org", "nhs.uk", "espn.com", "skysports.com",
    "foxsports.com", "sports.yahoo.com", "openai.com", "apple.com"
}


def classify_authority_tier(domain: str, publisher: str = "") -> Tuple[int, float, str]:
    d = (domain or "").strip().lower().lstrip("www.")
    p = (publisher or "").strip().lower()

    if d in TIER1_DOMAINS or any(d.endswith(suf) for suf in TIER1_SUFFIXES):
        return 1, 1.00, "Official Government / Institutional Record"
    if any(d.endswith(suf) for suf in TIER2_ACADEMIC_SUFFIXES):
        return 2, 0.92, "Academic / Research Institution"
    if d in TIER2_FACTCHECK_DOMAINS or any(k in p for k in ("fact check", "politifact", "snopes")):
        return 2, 0.92, "Recognized Fact-Checking / Primary Announcement"
    if d in TIER3_NEWS_DOMAINS or any(d.endswith("." + rd) for rd in TIER3_NEWS_DOMAINS):
        return 3, 0.82, "Reputable News / Reference Publication"
    if d in ("en.wikipedia.org", "wikipedia.org", "commons.wikimedia.org"):
        return 4, 0.70, "Encyclopedia Reference"
    return 5, 0.45, "Secondary / Unverified Source"


def decompose_claim(claim: str) -> Dict[str, Any]:
    """
    General-purpose Subject-Action-Object-Qualifier-Date extraction prior to Qwen inference.
    """
    normalized = (
        (claim or "")
        .replace("\u2013", "-")
        .replace("\u2014", "-")
        .replace("\u2012", "-")
        .replace("\u2015", "-")
        .replace("\u2212", "-")
        .replace("\u2018", "'")
        .replace("\u2019", "'")
        .replace("\u201c", '"')
        .replace("\u201d", '"')
    )
    text = re.sub(r"\s+", " ", normalized.strip())
    dates = list(dict.fromkeys(re.findall(r"\b(?:1\d{3}|20\d{2})\b", text)))
    numbers = list(dict.fromkeys(re.findall(r"\b\d+(?:,\d{3})*(?:\.\d+)?\b", text)))

    # Extract capitalized multi-word entity phrases (never glue across prepositions "in"/"on" or include standalone months)
    months = {"january", "february", "march", "april", "may", "june", "july", "august", "september", "october", "november", "december"}
    entities = []
    for m in re.finditer(r"\b[A-Z][A-Za-z0-9\-']*(?:\s+(?:(?:of|the|for|and)\s+)?[A-Z][A-Za-z0-9\-']*){0,4}\b", text):
        ent = m.group(0).strip()
        if len(ent) >= 2 and ent.lower() not in ({"the", "this", "that", "in", "on", "at", "after", "before"} | months):
            if ent not in entities:
                entities.append(ent)

    subject = ""
    action = ""
    obj = ""
    qualifier = ""

    # Pattern A: Subject <achievement/role verb> Object (for|in|at) Qualifier
    # Use greedy Object match before the final (for|in|at) so "Award for Best Actor for Film X" splits at "Film X"
    m_ach = re.match(
        r"^(?:the\s+)?(.+?)\s+(won|was awarded|awarded|received|earned|honored with|honoured with|nominated for|directed|wrote|composed|invented|discovered|founded)\s+(.+)\s+(?:for|in|at|from)\s+(.+?)(?:[.?!]|$)",
        text,
        re.IGNORECASE,
    )
    if not m_ach:
        m_ach = re.match(
            r"^(?:the\s+)?(.+?)\s+(won|was awarded|awarded|received|earned|honored with|honoured with|nominated for|directed|wrote|composed|invented|discovered|founded)\s+(.+?)(?:[.?!]|$)",
            text,
            re.IGNORECASE,
        )
    if m_ach:
        subject = m_ach.group(1).strip(" ,.")
        action = m_ach.group(2).strip().lower()
        obj = m_ach.group(3).strip(" ,.")
        qualifier = (m_ach.group(4) if m_ach.lastindex and m_ach.lastindex >= 4 else "").strip(" ,.")
    else:
        # Pattern B: General Subject <copula/verb> Predicate
        m_gen = re.match(
            r"^(?:the\s+)?(.+?)\s+(is|are|was|were|has|have|had|served|took\s+oath|sworn\s+in|elected|appointed|became|announced|acquired|merged|launched|declared|eradicated|defeated|released|completed|orbits?|revolves?|causes?|contains?|travels?|flows?|located)\s+(.+?)(?:[.?!]|$)",
            text,
            re.IGNORECASE,
        )
        if m_gen:
            subject = m_gen.group(1).strip(" ,.")
            action = m_gen.group(2).strip().lower()
            obj = m_gen.group(3).strip(" ,.")
        else:
            subject = entities[0] if entities else text[:60]

    # Separate trailing year from qualifier if e.g. "Soorarai Pottru in 2022"
    if qualifier:
        qualifier_clean = re.sub(r"\s*\b(?:in|on|during)\s+(?:1\d{3}|20\d{2})\b", "", qualifier, flags=re.IGNORECASE).strip(" ,.")
        if qualifier_clean:
            qualifier = qualifier_clean

    return {
        "raw": text,
        "subject": subject,
        "action": action,
        "object": obj,
        "qualifier": qualifier,
        "dates": dates,
        "numbers": numbers,
        "entities": entities,
    }


def _focused_excerpt(full_text: str, claim: str, decomp: Dict[str, Any], max_len: int = 340) -> str:
    """
    Extracts a <= max_len character window centered around the highest-scoring
    claim keywords, qualifiers, dates, and action terms within the retrieved text.
    """
    clean = re.sub(r"\s+", " ", (full_text or "").strip())
    if len(clean) <= max_len:
        return clean

    stop = {"the", "and", "for", "with", "from", "was", "were", "are", "has", "have", "that", "this", "into"}
    weighted_terms: Dict[str, int] = {}

    for tok in re.findall(r"[a-zA-Z0-9]{3,}", (decomp.get("qualifier") or "").lower()):
        if tok not in stop:
            weighted_terms[tok] = max(weighted_terms.get(tok, 0), 7)
    for d in decomp.get("dates", []) + decomp.get("numbers", []):
        weighted_terms[str(d).lower()] = max(weighted_terms.get(str(d).lower(), 0), 6)
    for tok in re.findall(r"[a-zA-Z0-9]{3,}", (decomp.get("object") or "").lower()):
        if tok not in stop:
            weighted_terms[tok] = max(weighted_terms.get(tok, 0), 4)
    for tok in re.findall(r"[a-zA-Z0-9]{3,}", (decomp.get("action") or "").lower()):
        if tok not in stop:
            weighted_terms[tok] = max(weighted_terms.get(tok, 0), 3)
    for tok in re.findall(r"[a-zA-Z0-9]{3,}", (claim or "").lower()):
        if tok not in stop:
            weighted_terms[tok] = max(weighted_terms.get(tok, 0), 2)
    for tok in re.findall(r"[a-zA-Z0-9]{3,}", (decomp.get("subject") or "").lower()):
        if tok not in stop:
            weighted_terms[tok] = max(weighted_terms.get(tok, 0), 1)

    if not weighted_terms:
        return clean[:max_len]

    # Sliding-window scan over character offsets (step 40 chars) to find peak claim-slot density
    clean_low = clean.lower()
    best_score = -1
    best_start = 0
    step = 40
    for start in range(0, max(1, len(clean) - max_len + 1), step):
        win = clean_low[start : start + max_len]
        sc = sum(w for term, w in weighted_terms.items() if term in win)
        if sc > best_score:
            best_score = sc
            best_start = start

    # Also check tail window if text length is not aligned to step
    tail_start = max(0, len(clean) - max_len)
    tail_win = clean_low[tail_start : tail_start + max_len]
    tail_sc = sum(w for term, w in weighted_terms.items() if term in tail_win)
    if tail_sc > best_score:
        best_score = tail_sc
        best_start = tail_start

    if best_score <= 0:
        return clean[:max_len]

    # Refine window to start on a word boundary when possible
    if best_start > 0:
        space_pos = clean.find(" ", best_start)
        if space_pos != -1 and space_pos - best_start < 25:
            best_start = space_pos + 1
    end_pos = min(len(clean), best_start + max_len)
    excerpt = clean[best_start:end_pos].strip()
    if end_pos < len(clean):
        last_space = excerpt.rfind(" ")
        if last_space > max_len // 2:
            excerpt = excerpt[:last_space].strip()
    return excerpt


def rank_and_format_evidence(claim: str, decomp: Dict[str, Any], sources: List[Dict[str, Any]], max_sources: int = 4) -> List[Dict[str, Any]]:
    """
    Ranks retrieved sources by Authority Tier + linked slot relevance and keeps top 3-4 concise snippets.
    """
    seen = set()
    scored = []
    slot_words = [
        t for t in re.findall(r"[a-zA-Z0-9]{3,}", f"{decomp.get('subject','')} {decomp.get('object','')} {decomp.get('qualifier','')}".lower())
        if t not in {"the", "and", "for", "with", "from", "was", "were", "are", "has", "have"}
    ]

    for src in (sources or []):
        if not isinstance(src, dict):
            continue
        title = (src.get("title") or "").strip()
        body = (src.get("snippet") or src.get("extract") or src.get("details") or "").strip()
        url = (src.get("url") or "").strip()
        if not title and not body:
            continue
        dedup_key = url or title.lower()
        if dedup_key in seen:
            continue
        seen.add(dedup_key)

        domain = (src.get("domain") or "").strip()
        publisher = (src.get("publisher") or src.get("name") or domain or "Source").strip()
        tier, tier_weight, tier_label = classify_authority_tier(domain, publisher)

        combined_low = f"{title} {body}".lower()
        hits = sum(1 for w in set(slot_words) if w in combined_low)
        rel_ratio = hits / max(1, len(set(slot_words)))
        rank_score = (5 - tier) * 20.0 + (rel_ratio * 35.0) - (25.0 if len(combined_low) < 40 else 0.0)

        focused = _focused_excerpt(body, claim, decomp, max_len=340)
        scored.append({
            "rank_score": rank_score,
            "tier": tier,
            "tier_weight": tier_weight,
            "tier_label": tier_label,
            "title": title,
            "publisher": publisher,
            "domain": domain,
            "url": url,
            "published_date": src.get("published_date") or "",
            "focused_snippet": focused,
            "raw_body": body,
            "rel_ratio": rel_ratio,
        })

    scored.sort(key=lambda x: -x["rank_score"])
    return scored[:max_sources]


def check_entity_relation_contradiction(decomp: Dict[str, Any], ranked_sources: List[Dict[str, Any]]) -> Optional[Dict[str, Any]]:
    """
    Detects general Entity-Relation Qualifier Contradictions:
    e.g., claim attributes an award/work/role to Qualifier/Work B, while authoritative evidence
    explicitly links Subject + Award/Role to a DIFFERENT Work A (without Qualifier B).
    """
    action = decomp.get("action", "")
    subj = (decomp.get("subject") or "").strip().lower()
    obj = (decomp.get("object") or "").strip().lower()
    qual = (decomp.get("qualifier") or "").strip().lower()

    if not subj or not obj:
        return None

    # Role / Officeholder Tenure Contradiction Check:
    # e.g., "<Person A> served as <Office> from <Y1> to <Y2>" while authoritative officeholder list shows <Person B> held it.
    if re.search(r"\b(?:served|was|is|acted|held)\b", action) and re.search(r"\b(?:prime minister|president|chief minister|chancellor|governor|mayor|ceo|king|queen)\b", obj):
        dates = decomp.get("dates", [])
        if dates:
            subj_last = [t for t in re.findall(r"[a-z]{3,}", subj) if t not in {"the", "and"}]
            y1 = str(dates[0])
            for idx, src in enumerate(ranked_sources):
                if src["tier"] > 4:
                    continue
                body = f"{src['title']}. {src['raw_body']}"
                body_low = body.lower()
                if "list of " in src["title"].lower() and y1 in body_low:
                    if subj not in body_low:
                        return {
                            "idx": idx,
                            "source": src,
                            "reason": f"Authoritative officeholder record ({src['title']}) for {y1} does not list {decomp['subject']}.",
                        }

    if not qual:
        return None
    if not re.search(r"\b(?:won|awarded|received|earned|honored|honoured|nominated|directed|wrote|composed)\b", action):
        return None

    subj_tokens = [t for t in re.findall(r"[a-z]{3,}", subj) if t not in {"the", "and"}]
    obj_tokens = [t for t in re.findall(r"[a-z]{3,}", obj) if t not in {"the", "for", "best", "award"}]
    qual_clean = re.sub(r"^(?:the|a|an)\s+", "", qual).strip()
    if len(qual_clean) < 3 or not subj_tokens or not obj_tokens:
        return None

    for idx, src in enumerate(ranked_sources):
        if src["tier"] > 4:
            continue
        text = f"{src['title']}. {src['raw_body']}"
        text_low = text.lower()
        if not any(st in text_low for st in subj_tokens):
            continue
        if sum(1 for ot in obj_tokens if ot in text_low) < min(2, len(obj_tokens)):
            continue

        # Look for explicit attribution "for <ActualWork>" in the authoritative source
        for m in re.finditer(r"\bfor\s+(?:her|his|their|the\s+film|the\s+movie|the\s+book|the\s+song|the\s+novel)?\s*[\"']?([A-Z][A-Za-z0-9'\-:]+(?:\s+[A-Z][A-Za-z0-9'\-:]+){0,4})[\"']?", text):
            found_work = m.group(1).strip(" ,.\"'").lower()
            if (
                found_work.startswith("best ")
                or found_work.startswith("leading ")
                or found_work.startswith("supporting ")
                or found_work in {"best", "the", "india", "film", "physics", "chemistry", "literature", "peace", "medicine", "economics", "his role", "her role", "their role", "his performance", "her performance", "lifetime achievement"}
            ):
                continue
            # Only flag contradiction if ClaimQualifier is genuinely absent from the source (or not linked to the award) AND found_work is a distinct work
            if found_work != qual_clean and qual_clean not in found_work and found_work not in qual_clean:
                if qual_clean not in text_low:
                    return {
                        "idx": idx,
                        "source": src,
                        "reason": f"Retrieved evidence links {decomp['subject']}'s achievement to '{m.group(1).strip()}' rather than '{decomp['qualifier']}'.",
                    }
    return None


def calibrate_trust_score(verdict: str, ref_sources: List[Dict[str, Any]], decomp: Dict[str, Any]) -> Any:
    if verdict == "NULL":
        return "N/A"
    if not ref_sources:
        return "N/A" if verdict == "NULL" else (25 if verdict == "FALSE" else 74)

    best_tier = min(s["tier"] for s in ref_sources)
    avg_rel = sum(s.get("rel_ratio", 0.5) for s in ref_sources) / max(1, len(ref_sources))
    agreement_bonus = min(8, (len(ref_sources) - 1) * 4)

    if verdict == "TRUE":
        tier_floor = {1: 89, 2: 84, 3: 80, 4: 74, 5: 68}.get(best_tier, 74)
        score = int(round(tier_floor + agreement_bonus + (avg_rel * 5)))
        return max(72, min(97, score))
    if verdict == "FALSE":
        tier_floor = {1: 12, 2: 15, 3: 18, 4: 22, 5: 26}.get(best_tier, 22)
        score = int(round(tier_floor - min(4, (len(ref_sources) - 1) * 2)))
        return max(8, min(32, score))
    # MISLEADING
    return max(25, min(50, int(round(36 + (avg_rel * 8)))))


def build_three_line_explanation(
    verdict: str,
    claim: str,
    reason: str,
    ref_src: Optional[Dict[str, Any]] = None,
    ranked: Optional[List[Dict[str, Any]]] = None,
) -> str:
    """Build a concise 3-line factual explanation (Finding, Factual Context, Source & Takeaway)."""
    v_up = (verdict or "NULL").strip().upper()
    pub = (ref_src or {}).get("publisher") or "retrieved external archives"
    tier = (ref_src or {}).get("tier")

    # Line 1: Core Finding
    if v_up in {"TRUE", "SUPPORTED", "VERIFIED"}:
        line1 = f"Core Finding: Retrieved evidence from {pub} corroborates this claim."
    elif v_up in {"FALSE", "CONTRADICTED"}:
        line1 = f"Core Finding: Retrieved evidence from {pub} directly contradicts this claim."
    elif v_up == "MISLEADING":
        line1 = f"Core Finding: Retrieved evidence from {pub} confirms part of this claim while contradicting or qualifying key details."
    else:
        line1 = "Core Finding: Available records do not provide sufficient authoritative evidence to confirm or refute this claim."

    # Line 2: Factual Context / What is True
    raw_ctx = (reason or "").strip()
    if not raw_ctx and ref_src:
        raw_ctx = str(ref_src.get("focused_snippet") or ref_src.get("title") or "").strip()
    raw_ctx = re.sub(r"\s+", " ", raw_ctx)
    if len(raw_ctx) > 170:
        cut = raw_ctx[:170].rsplit(" ", 1)[0].rstrip(" ,;:")
        raw_ctx = cut + "..."
    if raw_ctx and not raw_ctx.endswith((".", "!", "?")):
        raw_ctx += "."
    line2 = f"Factual Context: {raw_ctx}" if raw_ctx else "Factual Context: No verified primary-source record matched all specific claim details."

    # Line 3: Source & Risk Takeaway
    if v_up in {"TRUE", "SUPPORTED", "VERIFIED"}:
        tier_txt = f" (Tier {tier})" if tier else ""
        line3 = f"Source & Takeaway: Verified against {pub}{tier_txt}; reliable with no contradictions found."
    elif v_up in {"FALSE", "CONTRADICTED"}:
        tier_txt = f" (Tier {tier})" if tier else ""
        line3 = f"Source & Takeaway: Refuted by {pub}{tier_txt}; treat this claim as misinformation and avoid sharing."
    elif v_up == "MISLEADING":
        tier_txt = f" (Tier {tier})" if tier else ""
        line3 = f"Source & Takeaway: Qualified by {pub}{tier_txt}; verify the omitted context before relying on this claim."
    else:
        line3 = "Source & Takeaway: No authoritative corroboration or refutation found; wait for primary institutional confirmation."

    return f"{line1}\n{line2}\n{line3}"


def verify_claim_with_slm(
    predictor: Any,
    claim: str,
    sources: List[Dict[str, Any]],
    allow_knowledge_fallback: bool = False,
) -> Dict[str, Any]:
    decomp = decompose_claim(claim)
    ranked = rank_and_format_evidence(claim, decomp, sources, max_sources=4)
    if len(ranked) > 1 and min(x["tier"] for x in ranked) <= 4:
        ranked = [x for x in ranked if x["tier"] <= 4]

    if not ranked:
        if allow_knowledge_fallback and predictor is not None:
            kb_prompt = (
                "You are a strict factual verification engine. Evaluate the following claim using established world knowledge.\n"
                "Rules:\n"
                "- Output verdict TRUE ONLY if the claim is an established, well-known historical, scientific, geographic, or public fact you are highly certain of.\n"
                "- Output verdict FALSE if you are certain the claim is factually false.\n"
                "- Output verdict NULL if the claim is speculative, future/unverified, a private rumor, or an unconfirmed corporate/financial event.\n"
                "Respond with ONE JSON object ONLY: {\"verdict\":\"TRUE|FALSE|NULL\",\"confidence\":0.00,\"reason\":\"short factual explanation\"}\n\n"
                f"CLAIM: {claim}\n"
            )
            try:
                raw_kb = predictor.generate_chat_response(
                    prompt=kb_prompt,
                    history=[],
                    system_prompt="You are a precise JSON-only fact-verification judge.",
                    max_tokens=95,
                    temperature=0.05,
                )
                kb_text = str((raw_kb or {}).get("reply") or "")
                m_kb = re.search(r"\{.*?\}", kb_text, re.DOTALL)
                if m_kb:
                    kb_json = json.loads(m_kb.group(0))
                    kb_verdict = str(kb_json.get("verdict") or "NULL").strip().upper()
                    kb_conf = float(kb_json.get("confidence") or 0.0)
                    kb_reason = str(kb_json.get("reason") or "").strip()
                    if kb_verdict in ("TRUE", "SUPPORTED") and kb_conf >= 0.78:
                        cal_score = max(70, min(85, int(round(70 + (kb_conf - 0.78) * 65))))
                        expl_text = kb_reason or "Verified via model knowledge synthesis."
                        return {
                            "success": True,
                            "verdict": "TRUE",
                            "confidence": round(kb_conf, 3),
                            "trust_score": cal_score,
                            "explanation": expl_text,
                            "original_explanation": build_three_line_explanation(
                                "TRUE",
                                claim,
                                expl_text,
                                {"publisher": "Model Knowledge Synthesis (Qwen 2.5 1.5B)", "tier": 3},
                            ),
                            "decomposition": decomp,
                            "ranked_sources": [],
                            "method": "slm_knowledge_synthesis",
                        }
                    null_expl = kb_reason or "Insufficient model confidence without external sources."
                    return {
                        "success": True,
                        "verdict": "NULL",
                        "confidence": round(kb_conf, 3),
                        "trust_score": "N/A",
                        "explanation": null_expl,
                        "original_explanation": build_three_line_explanation("NULL", claim, null_expl),
                        "decomposition": decomp,
                        "ranked_sources": [],
                        "method": "insufficient_evidence",
                    }
            except Exception:
                pass

        no_ev_expl = "No authoritative retrieved evidence was provided to verify or refute this claim."
        return {
            "success": True,
            "verdict": "NULL",
            "confidence": 0.0,
            "trust_score": "N/A",
            "explanation": no_ev_expl,
            "original_explanation": build_three_line_explanation("NULL", claim, no_ev_expl),
            "decomposition": decomp,
            "ranked_sources": [],
            "method": "insufficient_evidence",
        }

    # 1. Deterministic Entity-Relation Qualifier Contradiction Check
    rel_conflict = check_entity_relation_contradiction(decomp, ranked)
    if rel_conflict is not None:
        src = rel_conflict["source"]
        score = calibrate_trust_score("FALSE", [src], decomp)
        return {
            "success": True,
            "verdict": "FALSE",
            "trust_score": score,
            "explanation": rel_conflict["reason"],
            "original_explanation": build_three_line_explanation("FALSE", claim, rel_conflict["reason"], src, ranked),
            "source_idx": rel_conflict["idx"] + 1,
            "matched_source": {k: v for k, v in src.items() if k != "raw_body"},
            "decomposition": decomp,
            "ranked_sources": [{k: v for k, v in s.items() if k != "raw_body"} for s in ranked],
            "method": "entity_relation_contradiction",
        }

    # 2. Strict Evidence-Bound Qwen 2.5 1.5B Deterministic Decoding
    ev_lines = []
    for idx, s in enumerate(ranked, start=1):
        snippet_clean = f"{s['title']}. {s['focused_snippet']}".strip(" .")
        if len(snippet_clean) > 380:
            snippet_clean = snippet_clean[:380]
        ev_lines.append(f"{idx}) [Tier {s['tier']} | {s['publisher']}] {snippet_clean}")

    slot_parts = []
    if decomp.get("subject"):
        slot_parts.append(f"Subject={decomp['subject']}")
    if decomp.get("action"):
        slot_parts.append(f"Action={decomp['action']}")
    if decomp.get("object"):
        slot_parts.append(f"Object={decomp['object']}")
    if decomp.get("qualifier"):
        slot_parts.append(f"Qualifier/Work={decomp['qualifier']}")
    if decomp.get("dates"):
        slot_parts.append(f"Dates={','.join(decomp['dates'])}")
    slots_line = " | ".join(slot_parts) if slot_parts else "Subject=N/A"

    sys_prompt = (
        "You are a strict evidence-only factual verifier. NEVER rely on pretraining memory or parametric entity associations.\n"
        "Compare CLAIM SLOTS and KEY QUALIFIERS/COUNTS (e.g., 'permanently', 'two natural moons', 'all types', 'officially confirmed') strictly against EVIDENCE:\n"
        "- TRUE: EVIDENCE explicitly confirms ALL key slots, counts, and permanence/scope qualifiers.\n"
        "- FALSE: EVIDENCE disproves the claim, describes a TEMPORARY asteroid/quasi-moon/mini-moon when the claim asserts permanent moons, or contradicts the exact count/permanence/Work/Entity/Date.\n"
        "- MISLEADING: EVIDENCE confirms part of the claim while contradicting or qualifying another part/scope.\n"
        "- NULL: EVIDENCE merely mentions a named agency (e.g., NASA) on an unrelated topic, omits key qualifiers/counts, or cannot confirm/refute the linked relation.\n"
        "Respond with ONE JSON object ONLY: {\"verdict\":\"TRUE|FALSE|MISLEADING|NULL\",\"idx\":1,\"reason\":\"concise grounded reason\"}"
    )

    prompt = (
        f"CLAIM: {claim}\n"
        f"SLOTS: {slots_line}\n"
        f"EVIDENCE:\n" + "\n".join(ev_lines) + "\n"
        "Verify strictly against EVIDENCE ONLY. JSON:"
    )

    slm_res = predictor.generate_chat_response(
        prompt=prompt,
        history=[],
        system_prompt=sys_prompt,
        max_tokens=96,
        temperature=0.0,
        top_p=1.0,
    )

    reply = (slm_res.get("reply") or "").strip()
    parsed = None
    m_json = re.search(r"\{[^{}]*\}", reply, re.DOTALL)
    if m_json:
        try:
            parsed = json.loads(m_json.group(0))
        except Exception:
            parsed = None

    verdict = "NULL"
    reason = "Retrieved evidence was inconclusive for the specific claim relations."
    src_idx = 1

    if isinstance(parsed, dict):
        raw_v = str(parsed.get("verdict") or "NULL").strip().upper()
        if raw_v in {"SUPPORTED", "VERIFIED", "VERIFIED / TRUE", "TRUE"}:
            verdict = "TRUE"
        elif raw_v in {"CONTRADICTED", "FALSE"}:
            verdict = "FALSE"
        elif raw_v == "MISLEADING":
            verdict = "MISLEADING"
        else:
            verdict = "NULL"

        try:
            src_idx = int(parsed.get("idx") or 1)
        except Exception:
            src_idx = 1
        if src_idx < 1 or src_idx > len(ranked):
            src_idx = 1
        reason = str(parsed.get("reason") or reason).strip()

    # Deterministic qualifier & permanence contradiction check (e.g. "two natural moons permanently" vs "temporary" / "quasi-moon" / "only natural satellite")
    claim_low = claim.lower()
    all_src_text = " ".join(f"{s['title']} {s['raw_body']}".lower() for s in ranked)
    if (
        ("earth" in claim_low and re.search(r"\b(?:two|2|multiple|several|second)\b", claim_low) and re.search(r"\bmoons?\b", claim_low))
        or (re.search(r"\bpermanently?\b", claim_low) and re.search(r"\b(?:natural\s+moons?|moons?)\b", claim_low))
    ):
        if re.search(r"\b(?:temporary|temporarily|quasi-moon|quasi-satellite|mini-moon|minimoon|asteroid|only\s+natural\s+satellite)\b", all_src_text):
            verdict = "FALSE"
            reason = "Retrieved evidence describes a temporary quasi-moon/asteroid or confirms Earth has only one natural satellite, contradicting the permanent multi-moon claim."

    # Safety guards against 1.5B double-negation or omission-as-contradiction confusion
    claim_has_neg = bool(re.search(r"\b(?:not|never|no|cannot|can't|don't|doesn't|didn't|isn't|aren't)\b", claim, re.I))
    if verdict == "FALSE":
        if re.search(r"\b(?:does not explicitly|does not mention|does not provide|doesn't provide|do not provide|does not contain|does not address|does not discuss|no information|no mention|not mentioned|cannot confirm|insufficient|neither confirms|different topic|off-topic|unrelated|not about|lacks the|omits)\b", reason, re.I):
            verdict = "NULL"
        elif claim_has_neg and re.search(r"\b(?:not effective|do not|does not|cannot|never|is not|are not)\b", reason, re.I) and not re.search(r"\b(?:false|incorrect|wrong|actually does|actually is)\b", reason, re.I):
            verdict = "TRUE"
        elif decomp.get("dates") and all(str(d).lower() in all_src_text for d in decomp.get("dates", [])):
            # Guard against 1.5B hallucinating "which is not accurate" while citing the exact same dates present in both claim and evidence
            reason_years = set(re.findall(r"\b(?:1\d{3}|20\d{2})\b", reason))
            claim_years = set(str(d) for d in decomp.get("dates", []))
            if reason_years and reason_years.issubset(claim_years) and re.search(r"\b(?:which is not accurate|not accurate)\b", reason, re.I):
                verdict = "NULL"
    elif verdict == "TRUE":
        if re.search(r"\b(?:instead of|rather than|different film|different work|not for|contradicts?|incorrect|wrong|false)\b", reason, re.I):
            verdict = "FALSE"
        else:
            missing_dates = [d for d in decomp.get("dates", []) if str(d).lower() not in all_src_text]
            if missing_dates:
                verdict = "NULL"
                reason = f"Retrieved evidence does not mention the claimed year(s): {', '.join(missing_dates)}."
            elif re.search(r"\bpermanently\b", claim_low) and "permanent" not in all_src_text:
                verdict = "NULL"
                reason = "Retrieved evidence does not confirm the permanence qualifier ('permanently')."
            elif decomp.get("qualifier") and len(decomp["qualifier"]) >= 4:
                q_low = decomp["qualifier"].lower()
                if not any(q_low in f"{s['title']} {s['raw_body']}".lower() for s in ranked):
                    verdict = "NULL"
                    reason = f"Retrieved evidence does not mention the claimed qualifier '{decomp['qualifier']}'."
            if verdict == "TRUE" and decomp.get("object"):
                obj_toks = [t for t in re.findall(r"[a-z]{4,}", decomp["object"].lower()) if t not in {"the", "and", "for", "with", "from", "all", "every", "plan", "plans", "announced"}]
                if len(obj_toks) >= 2:
                    hits = sum(1 for t in obj_toks if t in all_src_text)
                    if hits < max(1, (len(obj_toks) + 1) // 2):
                        verdict = "NULL"
                        reason = "Retrieved evidence does not confirm the specific claim details."

    print("VERDICT:", verdict, "|", reason)
    ref_src = ranked[src_idx - 1]
    trust_score = calibrate_trust_score(verdict, [ref_src], decomp)

    return {
        "success": True,
        "verdict": verdict,
        "trust_score": trust_score,
        "explanation": reason,
        "original_explanation": build_three_line_explanation(verdict, claim, reason, ref_src, ranked),
        "source_idx": src_idx,
        "matched_source": {k: v for k, v in ref_src.items() if k != "raw_body"},
        "decomposition": decomp,
        "ranked_sources": [{k: v for k, v in s.items() if k != "raw_body"} for s in ranked],
        "metrics": slm_res.get("metrics", {}),
        "method": "slm_grounded_verify",
    }
