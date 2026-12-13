<div class="support-chatbot" data-support-chatbot data-endpoint="{{ route('chatbot.message') }}">
    <button class="support-chatbot__launcher" type="button" data-chat-open aria-controls="support-chat-panel" aria-expanded="false" aria-label="Open Support Buddy chat">
        <img class="support-chatbot__launcher-art" src="{{ asset('assets/images/support-buddy-avatar.png') }}" width="44" height="44" alt="Support Buddy child avatar">
        <span class="support-chatbot__launcher-label">Ask Support Buddy</span>
    </button>

    <section class="support-chatbot__panel" id="support-chat-panel" data-chat-panel role="dialog" aria-label="Support Buddy chat" aria-modal="false" hidden>
        <header class="support-chatbot__header">
            <div class="support-chatbot__identity">
                <img class="support-chatbot__mini-mascot" src="{{ asset('assets/images/support-buddy-avatar.png') }}" width="42" height="42" alt="">
                <div><strong>Support Buddy</strong><span>Here to help you explore</span></div>
            </div>
            <div class="support-chatbot__window-actions">
                <button type="button" data-chat-minimize aria-label="Minimize Support Buddy">−</button>
                <button type="button" data-chat-close aria-label="Close Support Buddy">×</button>
            </div>
        </header>

        <div class="support-chatbot__messages" data-chat-messages role="log" aria-live="polite" aria-relevant="additions text">
            <div class="support-chatbot__message support-chatbot__message--buddy">
                <p>Hello! 💛 I'm your Support Buddy. Ask me about Down syndrome or Downstream’s doctors, activities, lessons and appointments. I provide general education, not personal medical advice.</p>
            </div>
        </div>
        <div class="support-chatbot__typing" data-chat-typing role="status" aria-label="Support Buddy is typing" hidden><span></span><span></span><span></span></div>
        <form class="support-chatbot__form" data-chat-form>
            <label class="support-chatbot__sr-only" for="support-chat-input">Your message</label>
            <textarea id="support-chat-input" name="message" rows="1" maxlength="{{ config('chatbot.max_message_length', 500) }}" placeholder="Ask about Down syndrome or Downstream…" data-chat-input required></textarea>
            <button type="submit" data-chat-send aria-label="Send message"><span aria-hidden="true">➤</span></button>
        </form>
        <p class="support-chatbot__privacy">Downstream guidance only. Please don’t share passwords, payment details or private patient information.</p>
    </section>
</div>
