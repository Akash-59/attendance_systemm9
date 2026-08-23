<?php
/**
 * includes/floating_chatbot.php
 * ------------------------------------------------------------------
 * Shared floating AI-assistant widget for the student and teacher
 * portals (Feature 2). Include this once, right before </body>, on
 * any page where the student/teacher is already logged in:
 *
 *   <?php include '../includes/floating_chatbot.php'; ?>
 *
 * It auto-detects the role from $_SESSION['user_type'] and posts to
 * the matching same-folder ai_chatbot_api.php (student/ or teacher/),
 * so the exact same include works unmodified in both portals.
 *
 * Design notes:
 * - Reuses the --bg/--surface/--text/--primary/--border/--shadow CSS
 *   custom properties already defined by each dashboard's own
 *   [data-theme="light"/"dark"] rules, so it automatically matches
 *   the current page's colour scheme and dark-mode toggle.
 * - Conversation history is kept in sessionStorage (per browser tab)
 *   so it survives navigating between pages in the same session.
 * - No external chat libraries - plain HTML/CSS/JS, ~1 file.
 */

if (!isset($_SESSION['user_type']) || !in_array($_SESSION['user_type'], ['student', 'teacher'], true)) {
    return; // safety net - only renders for logged-in students/teachers
}

$chatbot_role = $_SESSION['user_type']; // 'student' or 'teacher'
$chatbot_accent = $chatbot_role === 'teacher' ? 'var(--primary, #1E6B4F)' : 'var(--primary, #1E3A6D)';
$chatbot_suggestions = $chatbot_role === 'student'
    ? ['My attendance percentage', "Today's timetable", 'Subjects below 75%', 'How can I improve attendance?']
    : ["Today's classes", 'Attendance summary', 'Absent students', 'At risk students'];
?>
<style>
/* ---- Floating AI Chatbot widget (Feature 2) ---- */
#aiChatFab {
    position: fixed;
    bottom: 22px;
    right: 22px;
    width: 58px;
    height: 58px;
    border-radius: 50%;
    background: <?php echo $chatbot_accent; ?>;
    color: #fff;
    border: none;
    box-shadow: var(--shadow, 0 10px 30px rgba(0,0,0,0.25));
    cursor: pointer;
    z-index: 9998;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    transition: transform .18s ease;
}
#aiChatFab:hover { transform: scale(1.07); }
#aiChatPanel {
    position: fixed;
    bottom: 92px;
    right: 22px;
    width: 360px;
    max-width: calc(100vw - 32px);
    height: 500px;
    max-height: calc(100vh - 140px);
    background: var(--surface, #fff);
    color: var(--text, #182338);
    border: 1px solid var(--border, #e2e5ee);
    border-radius: 16px;
    box-shadow: var(--shadow, 0 20px 50px rgba(0,0,0,0.25));
    display: none;
    flex-direction: column;
    overflow: hidden;
    z-index: 9999;
    font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
}
#aiChatPanel.open { display: flex; }
#aiChatHeader {
    background: <?php echo $chatbot_accent; ?>;
    color: #fff;
    padding: 14px 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-shrink: 0;
}
#aiChatHeader .title { font-weight: 700; font-size: 15px; }
#aiChatHeader .sub { font-size: 11px; opacity: .85; }
#aiChatClose { background: none; border: none; color: #fff; font-size: 20px; cursor: pointer; line-height: 1; }
#aiChatMessages {
    flex: 1;
    overflow-y: auto;
    padding: 14px;
    background: var(--bg, #f5f6fa);
}
.ai-msg-row { display: flex; margin-bottom: 12px; }
.ai-msg-row.user { justify-content: flex-end; }
.ai-msg-bubble {
    max-width: 82%;
    padding: 10px 13px;
    border-radius: 14px;
    font-size: 13.5px;
    line-height: 1.45;
    white-space: pre-wrap;
    word-wrap: break-word;
}
.ai-msg-row.user .ai-msg-bubble {
    background: <?php echo $chatbot_accent; ?>;
    color: #fff;
    border-bottom-right-radius: 4px;
}
.ai-msg-row.bot .ai-msg-bubble {
    background: var(--surface, #fff);
    color: var(--text, #182338);
    border: 1px solid var(--border, #e2e5ee);
    border-bottom-left-radius: 4px;
}
.ai-typing { display: inline-flex; gap: 3px; padding: 2px 0; }
.ai-typing span {
    width: 6px; height: 6px; border-radius: 50%;
    background: var(--text-muted, #999);
    animation: aiTypingBlink 1.2s infinite ease-in-out;
}
.ai-typing span:nth-child(2) { animation-delay: .2s; }
.ai-typing span:nth-child(3) { animation-delay: .4s; }
@keyframes aiTypingBlink { 0%, 80%, 100% { opacity: .25; } 40% { opacity: 1; } }
#aiChatSuggestions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    padding: 0 14px 10px;
    background: var(--bg, #f5f6fa);
    flex-shrink: 0;
}
.ai-suggestion-chip {
    font-size: 11.5px;
    padding: 5px 10px;
    border-radius: 999px;
    border: 1px solid var(--border, #e2e5ee);
    background: var(--surface, #fff);
    color: var(--text, #182338);
    cursor: pointer;
    white-space: nowrap;
}
.ai-suggestion-chip:hover { border-color: <?php echo $chatbot_accent; ?>; }
#aiChatInputBar {
    display: flex;
    gap: 8px;
    padding: 10px;
    border-top: 1px solid var(--border, #e2e5ee);
    background: var(--surface, #fff);
    flex-shrink: 0;
}
#aiChatInput {
    flex: 1;
    border: 1px solid var(--border, #e2e5ee);
    background: var(--bg, #f5f6fa);
    color: var(--text, #182338);
    border-radius: 10px;
    padding: 9px 12px;
    font-size: 13.5px;
    outline: none;
}
#aiChatSend {
    background: <?php echo $chatbot_accent; ?>;
    color: #fff;
    border: none;
    border-radius: 10px;
    width: 40px;
    cursor: pointer;
    font-size: 15px;
}
#aiChatSend:disabled { opacity: .5; cursor: default; }
@media (max-width: 480px) {
    #aiChatPanel { width: calc(100vw - 20px); right: 10px; bottom: 82px; height: calc(100vh - 120px); }
    #aiChatFab { right: 16px; bottom: 16px; }
}
</style>

<button id="aiChatFab" title="Ask the AI assistant" aria-label="Open AI assistant">
    <i class="fas fa-robot"></i>
</button>

<div id="aiChatPanel">
    <div id="aiChatHeader">
        <div>
            <div class="title"><i class="fas fa-robot"></i> AI Assistant</div>
            <div class="sub"><?php echo $chatbot_role === 'teacher' ? 'Your classes & attendance' : 'Your attendance & timetable'; ?></div>
        </div>
        <button id="aiChatClose" aria-label="Close">&times;</button>
    </div>
    <div id="aiChatMessages"></div>
    <div id="aiChatSuggestions">
        <?php foreach ($chatbot_suggestions as $s): ?>
            <div class="ai-suggestion-chip" data-q="<?php echo htmlspecialchars($s); ?>"><?php echo htmlspecialchars($s); ?></div>
        <?php endforeach; ?>
    </div>
    <form id="aiChatInputBar">
        <input id="aiChatInput" type="text" placeholder="Ask me anything..." autocomplete="off">
        <button id="aiChatSend" type="submit"><i class="fas fa-paper-plane"></i></button>
    </form>
</div>

<script>
(function () {
    const ROLE = <?php echo json_encode($chatbot_role); ?>;
    const API_URL = 'ai_chatbot_api.php'; // resolves relative to the current student/ or teacher/ folder
    const STORAGE_KEY = 'ai_chat_history_' + ROLE;

    const fab = document.getElementById('aiChatFab');
    const panel = document.getElementById('aiChatPanel');
    const closeBtn = document.getElementById('aiChatClose');
    const messagesEl = document.getElementById('aiChatMessages');
    const form = document.getElementById('aiChatInputBar');
    const input = document.getElementById('aiChatInput');
    const sendBtn = document.getElementById('aiChatSend');
    const suggestionChips = document.querySelectorAll('.ai-suggestion-chip');

    // --- Minimal markdown: **bold**, newlines, "- " bullet lines ---
    function renderMarkdownLite(text) {
        const escaped = text
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/\*\*(.+?)\*\*/g, '<b>$1</b>');
        return escaped.replace(/\n/g, '<br>');
    }

    function addMessage(text, who, save = true) {
        const row = document.createElement('div');
        row.className = 'ai-msg-row ' + (who === 'user' ? 'user' : 'bot');
        const bubble = document.createElement('div');
        bubble.className = 'ai-msg-bubble';
        bubble.innerHTML = renderMarkdownLite(text);
        row.appendChild(bubble);
        messagesEl.appendChild(row);
        messagesEl.scrollTop = messagesEl.scrollHeight;

        if (save) {
            const history = loadHistory();
            history.push({ text, who });
            // keep last 40 messages per tab session
            sessionStorage.setItem(STORAGE_KEY, JSON.stringify(history.slice(-40)));
        }
    }

    function loadHistory() {
        try { return JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '[]'); }
        catch (e) { return []; }
    }

    function renderHistory() {
        const history = loadHistory();
        if (history.length === 0) {
            addMessage(ROLE === 'teacher'
                ? "Hi! Ask me about today's classes, attendance summaries, absentees, or at-risk students."
                : "Hi! Ask me about your attendance percentage, timetable, or how to improve.", 'bot', false);
            return;
        }
        history.forEach(m => addMessage(m.text, m.who, false));
    }

    function showTyping() {
        const row = document.createElement('div');
        row.className = 'ai-msg-row bot';
        row.id = 'aiTypingRow';
        row.innerHTML = '<div class="ai-msg-bubble"><span class="ai-typing"><span></span><span></span><span></span></span></div>';
        messagesEl.appendChild(row);
        messagesEl.scrollTop = messagesEl.scrollHeight;
    }
    function hideTyping() {
        const row = document.getElementById('aiTypingRow');
        if (row) row.remove();
    }

    async function sendMessage(text) {
        text = text.trim();
        if (!text) return;
        addMessage(text, 'user');
        input.value = '';
        sendBtn.disabled = true;
        showTyping();
        try {
            const res = await fetch(API_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ message: text })
            });
            const data = await res.json();
            hideTyping();
            addMessage(data.response || data.error || "Sorry, I couldn't process that.", 'bot');
        } catch (err) {
            hideTyping();
            addMessage('Network error contacting the assistant. Please try again.', 'bot');
        } finally {
            sendBtn.disabled = false;
        }
    }

    fab.addEventListener('click', function () {
        panel.classList.toggle('open');
        if (panel.classList.contains('open') && messagesEl.children.length === 0) {
            renderHistory();
        }
        if (panel.classList.contains('open')) input.focus();
    });
    closeBtn.addEventListener('click', function () { panel.classList.remove('open'); });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        sendMessage(input.value);
    });

    suggestionChips.forEach(chip => {
        chip.addEventListener('click', function () { sendMessage(chip.getAttribute('data-q')); });
    });
})();
</script>
