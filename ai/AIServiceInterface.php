<?php
/**
 * Contract every prediction engine must follow. A future real ML
 * model (e.g. a trained sklearn model served behind an HTTP endpoint,
 * or a cloud AutoML endpoint) can be dropped in by implementing this
 * same interface and switching AI_PROVIDER / the relevant class in
 * ai_config.php — no caller code changes required.
 */
interface AIPredictorInterface {
    /**
     * @param array $features ML-ready numeric feature vector (assoc array)
     * @return array Must include at least: score, level/label, confidence
     */
    public function predict(array $features): array;
}
