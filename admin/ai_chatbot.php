<?php
// admin/ai_chatbot.php - AI Chatbot UI (role: admin)
require_once '../config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') { redirect('../index.php'); }
require_once '../ai/ai_config.php';
$pageTitle = 'AI Chatbot';
require_once '../includes/admin_ai_header.php';
?>
<h3><i class="fas fa-comment-dots"></i> AI Chatbot <span class="badge bg-secondary" style="font-size:.6rem;">role: admin</span></h3>
<p class="text-muted">Try: <code>my attendance</code>, <code>top risk students</code>, <code>department comparison</code>, <code>fraud flags</code>.<?php if (!LLMClient::isEnabled()): ?> Free-form questions fall back to an LLM once LLM_API_KEY is set in ai/ai_config.php — until then, use the commands above.<?php endif; ?></p>

<div class="metric-card">
    <div id="chatLog" style="height:360px; overflow-y:auto; border:1px solid #e2e5ee; border-radius:10px; padding:.8rem; background:#fafbfe;"></div>
    <form id="chatForm" class="d-flex gap-2 mt-2">
        <input id="chatInput" class="form-control" placeholder="Ask the AI assistant…" autocomplete="off">
        <button class="btn btn-primary"><i class="fas fa-paper-plane"></i></button>
    </form>
</div>

<script>
const log = document.getElementById('chatLog');
function addMsg(text, who) {
    const div = document.createElement('div');
    div.className = 'mb-2';
    div.innerHTML = `<b>${who === 'me' ? 'You' : 'AI'}:</b> ${text.replace(/\n/g,'<br>')}`;
    log.appendChild(div);
    log.scrollTop = log.scrollHeight;
}
document.getElementById('chatForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const input = document.getElementById('chatInput');
    const msg = input.value.trim();
    if (!msg) return;
    addMsg(msg, 'me');
    input.value = '';
    try {
        const res = await fetch('ai_chatbot_api.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({message: msg}) });
        const data = await res.json();
        addMsg(data.response || data.error || 'No response.', 'ai');
    } catch (err) {
        addMsg('Error contacting the assistant.', 'ai');
    }
});
</script>
<?php require_once '../includes/admin_ai_footer.php'; ?>
