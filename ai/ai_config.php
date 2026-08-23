<?php
/**
 * ai_config.php
 * ------------------------------------------------------------------
 * Central configuration for every AI module (analytics, risk,
 * fraud, forecasting, chatbot, smart reports, recommendations).
 *
 * IMPORTANT ARCHITECTURE NOTE:
 * All AI logic in this project lives under ai/ and is accessed only
 * through AIService.php. Nothing in admin/, teacher/, student/, etc.
 * talks to a model directly. This means the statistical/rule-based
 * engine shipped here can be swapped for a real ML model or a
 * hosted LLM later by editing ONLY this file and the relevant
 * provider class in ai/providers/ — no changes needed anywhere else
 * in the ERP.
 * ------------------------------------------------------------------
 */

if (!defined('AI_PROVIDER')) {
    // 'rule_based'  -> statistical / heuristic engine, no external calls,
    //                  works out of the box, ML-ready feature vectors are
    //                  still computed and stored so a real model can be
    //                  trained on them later.
    // 'llm'         -> routes narrative generation (smart reports,
    //                  chatbot free-text, recommendation phrasing)
    //                  through an external LLM API. Numeric predictions
    //                  (risk/fraud/forecast) still use the statistical
    //                  engine for auditability, but the LLM is used to
    //                  explain/summarize results in natural language.
    define('AI_PROVIDER', 'rule_based');
}

// Fill these in to enable the 'llm' provider. Works with any
// Anthropic-Messages-API-compatible endpoint. Until LLM_API_KEY is set,
// LLMClient safely falls back to the template-based rule engine instead
// of failing.
if (!defined('LLM_API_URL'))   define('LLM_API_URL', 'https://api.anthropic.com/v1/messages');
if (!defined('LLM_API_KEY'))   define('LLM_API_KEY', '');           // <-- put your key here
if (!defined('LLM_MODEL'))     define('LLM_MODEL', 'claude-sonnet-5');
if (!defined('LLM_MAX_TOKENS'))define('LLM_MAX_TOKENS', 1024);

// Risk model thresholds (used by RiskPredictor). Tunable without touching code.
if (!defined('RISK_LOW_MAX'))      define('RISK_LOW_MAX', 30);
if (!defined('RISK_MEDIUM_MAX'))   define('RISK_MEDIUM_MAX', 55);
if (!defined('RISK_HIGH_MAX'))     define('RISK_HIGH_MAX', 80); // above this = Critical

// Fraud model thresholds (used by FraudDetector)
if (!defined('FRAUD_IMPOSSIBLE_GAP_SECONDS')) define('FRAUD_IMPOSSIBLE_GAP_SECONDS', 60); // two scans < 60s apart across sessions
if (!defined('FRAUD_GPS_MAX_DISTANCE_METERS')) define('FRAUD_GPS_MAX_DISTANCE_METERS', 300); // beyond campus radius

require_once __DIR__ . '/AIServiceInterface.php';
require_once __DIR__ . '/FeatureExtractor.php';
require_once __DIR__ . '/providers/LLMClient.php';
require_once __DIR__ . '/RiskPredictor.php';
require_once __DIR__ . '/FraudDetector.php';
require_once __DIR__ . '/Forecaster.php';
require_once __DIR__ . '/RecommendationEngine.php';
require_once __DIR__ . '/SmartReportGenerator.php';
require_once __DIR__ . '/Chatbot.php';
require_once __DIR__ . '/AIService.php';
