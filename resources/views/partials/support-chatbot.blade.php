<div class="support-chatbot" data-support-chatbot data-endpoint="{{ route('chatbot.message') }}">
    <button class="support-chatbot__launcher" type="button" data-chat-open aria-controls="support-chat-panel" aria-expanded="false" aria-label="Open Support Buddy chat">
        <svg class="support-chatbot__launcher-art" viewBox="0 0 56 56" role="img" aria-label="Colorful mismatched socks">
            <path d="M12 7h13v20c0 3 2 5 5 7l5 4c3 3 2 7-1 9-3 2-7 2-10 0l-8-6c-4-3-6-7-6-12V7Z" fill="#f8d96a" stroke="#254a63" stroke-width="2.2" stroke-linejoin="round"/>
            <path d="M12 14h13M12 20h13" stroke="#ef8ba8" stroke-width="3"/>
            <path d="M32 7h12v20c0 3 2 5 5 7l2 2c3 3 2 7-1 9-3 2-7 2-10 0l-7-5c-4-3-6-7-6-12V7Z" fill="#9bd7ee" stroke="#254a63" stroke-width="2.2" stroke-linejoin="round"/>
            <path d="M32 15h12M32 21h12" stroke="#ed9ac0" stroke-width="3"/>
            <circle cx="18" cy="30" r="2" fill="#254a63"/><circle cx="38" cy="30" r="2" fill="#254a63"/>
        </svg>
        <span class="support-chatbot__launcher-label">Ask Support Buddy</span>
    </button>

    <section class="support-chatbot__panel" id="support-chat-panel" data-chat-panel role="dialog" aria-label="Support Buddy chat" aria-modal="false" hidden>
        <header class="support-chatbot__header">
            <div class="support-chatbot__identity">
                <span class="support-chatbot__mini-mascot" aria-hidden="true">🧦</span>
                <div><strong>Support Buddy</strong><span>Here to help you explore</span></div>
            </div>
            <div class="support-chatbot__window-actions">
                <button type="button" data-chat-minimize aria-label="Minimize Support Buddy">−</button>
                <button type="button" data-chat-close aria-label="Close Support Buddy">×</button>
            </div>
        </header>

        <div class="support-chatbot__messages" data-chat-messages role="log" aria-live="polite" aria-relevant="additions text">
            <div class="support-chatbot__message support-chatbot__message--buddy">
                <p>Hello! 💛 I'm your Support Buddy. I'm here to help you explore our Down syndrome child support resources. How can I help you today?</p>
            </div>
        </div>
        <div class="support-chatbot__typing" data-chat-typing role="status" aria-label="Support Buddy is typing" hidden><span></span><span></span><span></span></div>
        <form class="support-chatbot__form" data-chat-form>
            <label class="support-chatbot__sr-only" for="support-chat-input">Your message</label>
            <textarea id="support-chat-input" name="message" rows="1" maxlength="1000" placeholder="Type a general question…" data-chat-input required></textarea>
            <button type="submit" data-chat-send aria-label="Send message"><span aria-hidden="true">➤</span></button>
        </form>
        <p class="support-chatbot__privacy">Keep questions general—please don't share a child's name, age, health, progress, or appointment details.</p>
    </section>
</div>
