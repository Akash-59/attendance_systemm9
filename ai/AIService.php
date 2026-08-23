<?php
/**
 * AIService
 * ------------------------------------------------------------------
 * Single entry point for every page in the ERP. Pages should never
 * instantiate RiskPredictor/FraudDetector/etc directly — go through
 * AIService::make($db) so the wiring (which provider, which feature
 * extractor instance) lives in one place.
 *
 * Usage from any admin/teacher/... page:
 *   require_once __DIR__ . '/../ai/ai_config.php';
 *   $ai = AIService::make($db);
 *   $risk = $ai->risk->scoreStudent($studentId);
 */
class AIService {
    public FeatureExtractor $featureExtractor;
    public RiskPredictor $risk;
    public FraudDetector $fraud;
    public Forecaster $forecaster;
    public RecommendationEngine $recommendations;
    public SmartReportGenerator $reports;
    public Chatbot $chatbot;

    private function __construct(mysqli $db) {
        $this->featureExtractor = new FeatureExtractor($db);
        $this->risk = new RiskPredictor($db, $this->featureExtractor);
        $this->fraud = new FraudDetector($db);
        $this->forecaster = new Forecaster($db, $this->featureExtractor);
        $this->recommendations = new RecommendationEngine($db);
        $this->reports = new SmartReportGenerator($db, $this->featureExtractor);
        $this->chatbot = new Chatbot($db, $this->featureExtractor, $this->risk);
    }

    public static function make(mysqli $db): self {
        return new self($db);
    }
}
