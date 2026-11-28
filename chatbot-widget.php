<!-- MySalon chat widget (included from each page) -->
<style>
  #msc {
    --msc-ink: #1f2a28;
    --msc-accent: #2f4f4a;
    --msc-paper: #f6f1e5;
    --msc-line: rgba(31, 42, 40, 0.18);
    position: fixed; right: 20px; bottom: 20px; z-index: 1000;
    font-family: "IBM Plex Sans", system-ui, sans-serif;
  }

  /* Stop the site's global button/input styles from leaking into the chat */
  #msc button, #msc input {
    text-transform: none; letter-spacing: normal; margin: 0;
    box-shadow: none; min-width: 0; width: auto;
  }

  #msc .msc-toggle {
    background: var(--msc-accent); color: #fff; border: 0; cursor: pointer;
    padding: 12px 20px; border-radius: 999px; font: 500 15px "IBM Plex Sans", sans-serif;
    box-shadow: 0 4px 14px rgba(0,0,0,.2);
  }
  #msc .msc-panel {
    display: none; flex-direction: column; width: 340px; max-width: calc(100vw - 40px);
    height: 460px; max-height: calc(100vh - 100px);
    background: var(--msc-paper); border: 1px solid var(--msc-line);
    border-radius: 14px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,.25);
  }
  #msc.open .msc-panel { display: flex; }
  #msc.open .msc-toggle { display: none; }

  #msc .msc-head {
    background: var(--msc-ink); color: #fff; padding: 12px 14px;
    display: flex; justify-content: space-between; align-items: center;
    font: 500 18px "Fraunces", Georgia, serif;
  }
  #msc .msc-head small {
    display: block; font: 400 12px "IBM Plex Sans", sans-serif; opacity: .75;
  }
  #msc .msc-close {
    background: none; border: 0; color: #fff; font-size: 22px;
    cursor: pointer; line-height: 1; padding: 0 4px;
  }

  #msc .msc-log {
    flex: 1; overflow-y: auto; padding: 12px;
    display: flex; flex-direction: column; gap: 8px;
  }
  #msc .msc-msg {
    max-width: 85%; padding: 9px 12px; border-radius: 12px;
    font-size: 14px; line-height: 1.45; white-space: pre-wrap;
  }
  #msc .msc-bot {
    background: #fff; color: var(--msc-ink);
    border: 1px solid var(--msc-line); align-self: flex-start;
  }
  #msc .msc-user {
    background: var(--msc-accent); color: #fff; align-self: flex-end;
  }

  #msc .msc-form {
    display: flex; gap: 6px; padding: 10px; border-top: 1px solid var(--msc-line);
  }
  #msc .msc-form input {
    flex: 1; padding: 9px 10px; border: 1px solid var(--msc-line); border-radius: 8px;
    font: 14px "IBM Plex Sans", sans-serif;
    background: #fff !important;
    color: #1f2a28 !important;
    caret-color: #1f2a28;
  }
  #msc .msc-form input::placeholder {
    color: #6b7573 !important;
    opacity: 1;
  }
  #msc .msc-form button {
    background: var(--msc-accent); color: #fff; border: 0; border-radius: 8px;
    padding: 0 14px; cursor: pointer; font: 500 14px "IBM Plex Sans", sans-serif;
  }
  #msc button:focus-visible, #msc input:focus-visible {
    outline: 2px solid var(--msc-accent); outline-offset: 2px;
  }
</style>

<div class="msc" id="msc">
  <button class="msc-toggle" id="mscToggle" aria-label="Open chat">Chat with Kasane Teto</button>
  <div class="msc-panel" role="dialog" aria-label="MySalon assistant">
    <div class="msc-head">
      <div>Kasane Teto <small>MySalon virtual assistant</small></div>
      <button class="msc-close" id="mscClose" aria-label="Close chat">&times;</button>
    </div>
    <div class="msc-log" id="mscLog" aria-live="polite"></div>
    <form class="msc-form" id="mscForm">
      <input id="mscInput" type="text" maxlength="500" placeholder="Ask about services, prices, booking..." autocomplete="off">
      <button type="submit" id="mscSend">Send</button>
    </form>
  </div>
</div>

<script>
(function () {
  // ---------- EDIT THESE ANSWERS TO MATCH YOUR SALON ----------
  const RULES = [
    { words: ["hour", "open", "close", "opening"],
      answer: "We're open Mon-Sat, 10am-8pm, and closed on Sunday." },

    { words: ["price", "cost", "how much", "rate", "haircut", "colour", "color", "treatment", "styling", "service"],
      answer: "Our services: Haircut RM40, Hair colouring from RM120, Treatment RM80, Styling RM60. See the Services page for details." },

    { words: ["book", "appointment", "reserve", "slot"],
      answer: "You can book on our Booking page. Please sign in first, then choose your service, date and time." },

    { words: ["cancel", "reschedule", "change my"],
      answer: "You can view or cancel your appointment on the My Booking page. Please cancel at least 24 hours before." },

    { words: ["contact", "email", "phone", "call", "address", "location", "where"],
      answer: "You can reach us at lynkarc440@gmail.com." },

    { words: ["thank"],
      answer: "You're welcome! Is there anything else I can help with?" },

    { words: ["hello", "hi", "hey", "good morning", "good afternoon"],
      answer: "Hi! I'm Kasane Teto, MySalon's assistant. Ask me about our services, prices, opening hours, or how to book." }
  ];
  const FALLBACK = "Sorry, I'm not sure about that. Please email lynkarc440@gmail.com and our team will help you.";
  // ------------------------------------------------------------

  function getReply(text) {
    const t = text.toLowerCase();
    for (const rule of RULES) {
      for (const w of rule.words) {
        const safe = w.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
        if (new RegExp("\\b" + safe).test(t)) return rule.answer;
      }
    }
    return FALLBACK;
  }

  const box = document.getElementById("msc");
  const log = document.getElementById("mscLog");
  const form = document.getElementById("mscForm");
  const input = document.getElementById("mscInput");

  function add(role, text) {
    const d = document.createElement("div");
    d.className = "msc-msg " + (role === "user" ? "msc-user" : "msc-bot");
    d.textContent = text;
    log.appendChild(d);
    log.scrollTop = log.scrollHeight;
    return d;
  }

  function openChat() {
    box.classList.add("open");
    if (!log.children.length) {
      add("bot", "Hi, I'm Kasane Teto, MySalon's virtual assistant. Ask me about our services, prices, opening hours, or how to book.");
    }
    input.focus();
  }

  document.getElementById("mscToggle").addEventListener("click", openChat);
  document.getElementById("mscClose").addEventListener("click", () => box.classList.remove("open"));

  form.addEventListener("submit", (e) => {
    e.preventDefault();
    const text = input.value.trim();
    if (!text) return;
    input.value = "";
    add("user", text);
    const wait = add("bot", "Typing...");
    setTimeout(() => {
      wait.textContent = getReply(text);
      log.scrollTop = log.scrollHeight;
    }, 400);
    input.focus();
  });
})();
</script>
