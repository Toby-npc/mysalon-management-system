<!-- MySalon chat widget (included from each page) -->
<style>
  #msc {
    --teto-red: #d62f4b;        /* main accent (her hair) */
    --teto-red-dark: #a81f38;   /* hover / stripe */
    --teto-ink: #2a2326;        /* charcoal header + text */
    --teto-paper: #fff4f2;      /* soft blush background */
    --teto-line: rgba(42, 35, 38, 0.16);
    position: fixed; right: 20px; bottom: 20px; z-index: 1000;
    font-family: "IBM Plex Sans", system-ui, sans-serif;
  }

  /* Stop the site's global button/input styles from leaking into the chat */
  #msc button, #msc input {
    text-transform: none; letter-spacing: normal; margin: 0;
    box-shadow: none; min-width: 0; width: auto;
  }

  /* Floating button */
  #msc .msc-toggle {
    background: var(--teto-red); color: #fff; border: 0; cursor: pointer;
    padding: 8px 22px 8px 10px; border-radius: 999px; font: 600 15px "IBM Plex Sans", sans-serif;
    display: inline-flex; align-items: center; gap: 10px;
    box-shadow: 0 6px 18px rgba(214, 47, 75, .45);
    transition: background .15s, transform .15s;
  }
  #msc .msc-toggle:hover { background: var(--teto-red-dark); transform: translateY(-2px); }
  #msc .msc-toggle img {
    width: 30px; height: 30px; border-radius: 50%; object-fit: cover;
    border: 2px solid #fff; background: #fff;
  }

  /* Chat panel */
  #msc .msc-panel {
    display: none; flex-direction: column; width: 340px; max-width: calc(100vw - 40px);
    height: 470px; max-height: calc(100vh - 100px);
    background: var(--teto-paper); border: 1px solid var(--teto-line);
    border-radius: 16px; overflow: hidden; box-shadow: 0 12px 32px rgba(42, 35, 38, .3);
  }
  #msc.open .msc-panel { display: flex; }
  #msc.open .msc-toggle { display: none; }

  /* Header */
  #msc .msc-head {
    background: var(--teto-ink); color: #fff; padding: 12px 14px;
    display: flex; justify-content: space-between; align-items: center; gap: 10px;
    border-bottom: 4px solid var(--teto-red);
  }
  #msc .msc-who { display: flex; align-items: center; gap: 10px; }
  #msc .msc-avatar {
    width: 38px; height: 38px; border-radius: 50%; background: var(--teto-red);
    overflow: hidden; border: 2px solid #fff; flex-shrink: 0;
  }
  #msc .msc-avatar img { width: 100%; height: 100%; object-fit: cover; display: block; }
  #msc .msc-name { font: 600 17px "Fraunces", Georgia, serif; line-height: 1.1; }
  #msc .msc-name small {
    display: block; font: 400 12px "IBM Plex Sans", sans-serif; opacity: .8; margin-top: 2px;
  }
  #msc .msc-close {
    background: none; border: 0; color: #fff; font-size: 24px;
    cursor: pointer; line-height: 1; padding: 0 4px;
  }

  /* Messages */
  #msc .msc-log {
    flex: 1; overflow-y: auto; padding: 12px;
    display: flex; flex-direction: column; gap: 8px;
  }
  #msc .msc-msg {
    max-width: 85%; padding: 9px 12px; border-radius: 14px;
    font-size: 14px; line-height: 1.45; white-space: pre-wrap;
  }
  #msc .msc-bot {
    background: #fff; color: var(--teto-ink);
    border: 1px solid var(--teto-line); border-left: 4px solid var(--teto-red);
    border-radius: 4px 14px 14px 14px; align-self: flex-start;
  }
  #msc .msc-user {
    background: var(--teto-red); color: #fff;
    border-radius: 14px 14px 4px 14px; align-self: flex-end;
  }

  /* Link buttons under a bot answer */
  #msc .msc-links { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
  #msc .msc-link {
    display: inline-block; padding: 6px 12px; border-radius: 999px;
    background: var(--teto-red); color: #fff; text-decoration: none;
    font: 600 13px "IBM Plex Sans", sans-serif;
  }
  #msc .msc-link:hover { background: var(--teto-red-dark); }

  /* Input row */
  #msc .msc-form {
    display: flex; gap: 6px; padding: 10px; border-top: 1px solid var(--teto-line);
    background: #fff;
  }
  #msc .msc-form input {
    flex: 1; padding: 9px 12px; border: 1px solid var(--teto-line); border-radius: 999px;
    font: 14px "IBM Plex Sans", sans-serif;
    background: #fff !important;
    color: #2a2326 !important;
    caret-color: var(--teto-red);
  }
  #msc .msc-form input::placeholder { color: #7a7073 !important; opacity: 1; }
  #msc .msc-form button {
    background: var(--teto-red); color: #fff; border: 0; border-radius: 999px;
    padding: 0 16px; cursor: pointer; font: 600 14px "IBM Plex Sans", sans-serif;
  }
  #msc .msc-form button:hover { background: var(--teto-red-dark); }
  #msc button:focus-visible, #msc input:focus-visible {
    outline: 2px solid var(--teto-red); outline-offset: 2px;
  }
</style>

<div class="msc" id="msc">
  <button class="msc-toggle" id="mscToggle" aria-label="Open chat">
    <img class="msc-img" alt="" src="kasane_teto.jpg">
    <span>Chat with Kasane Teto</span>
  </button>
  <div class="msc-panel" role="dialog" aria-label="MySalon assistant">
    <div class="msc-head">
      <div class="msc-who">
        <div class="msc-avatar" aria-hidden="true"><img class="msc-img" alt="" src="kasane_teto.jpg"></div>
        <div class="msc-name">Kasane Teto <small>MySalon virtual assistant</small></div>
      </div>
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
  // ---------- CHANGE THE PICTURE FILE NAME HERE ----------
  // Path is relative to the page that includes this widget.
  // Example: "kasane_teto.jpg" or "images/kasane_teto.jpg"
  const TETO_IMAGE = "asset/kasane_teto.jpg";

  // ---------- EDIT THESE ANSWERS TO MATCH YOUR SALON ----------
  // Page links used by the buttons. Change these to your real file names.
  const PAGES = {
    services:  "MySalon(SERVICES).php",
    booking:   "MySalon(BOOKING).php",
    myBooking: "MySalon(MYBOOKING).php",
    login:     "login.php",
    register:  "register.php"
  };

  const RULES = [
    { words: ["hour", "open", "close", "opening"],
      answer: "We're open Mon-Sat, 10am-8pm, and closed on Sunday." },

    { words: ["price", "cost", "how much", "rate", "haircut", "colour", "color", "treatment", "styling", "service"],
      answer: "Our services: Haircut RM40, Hair colouring from RM120, Treatment RM80, Styling RM60. See the Services page for details.",
      links: [{ label: "View Services", url: PAGES.services }] },

    { words: ["book", "appointment", "reserve", "slot"],
      answer: "You can book on our Booking page. Please sign in first, then choose your service, date and time.",
      links: [{ label: "Book Now", url: PAGES.booking }, { label: "Sign In", url: PAGES.login }] },

    { words: ["cancel", "reschedule", "change my"],
      answer: "You can view or cancel your appointment on the My Booking page. Please cancel at least 24 hours before.",
      links: [{ label: "My Booking", url: PAGES.myBooking }] },

    { words: ["login", "log in", "sign in", "register", "sign up", "account"],
      answer: "You can sign in or create an account here.",
      links: [{ label: "Sign In", url: PAGES.login }, { label: "Register", url: PAGES.register }] },

    { words: ["contact", "email", "phone", "call", "address", "location", "where"],
      answer: "You can reach us at lynkarc440@gmail.com." },

    { words: ["thank"],
      answer: "You're welcome! Is there anything else I can help with?" },

    { words: ["hello", "hi", "hey", "good morning", "good afternoon"],
      answer: "Hi! I'm Kasane Teto, MySalon's assistant. Ask me about our services, prices, opening hours, or how to book." }
  ];
  const FALLBACK = "Sorry, I'm not sure about that. Please email lynkarc440@gmail.com and our team will help you.";
  // ------------------------------------------------------------

  // Set the picture on every <img class="msc-img">
  document.querySelectorAll("#msc .msc-img").forEach(function (img) { img.src = TETO_IMAGE; });

  // Picks the keyword that appears EARLIEST in the user's message
  // (not the one listed first in RULES), and returns only that answer.
  function getReply(text) {
    const t = text.toLowerCase();
    let best = null;
    let bestPos = Infinity;

    for (const rule of RULES) {
      for (const w of rule.words) {
        const safe = w.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
        const m = new RegExp("\\b" + safe).exec(t);
        if (m && m.index < bestPos) {
          bestPos = m.index;
          best = rule;
        }
      }
    }
    return best || { answer: FALLBACK };
  }

  const box = document.getElementById("msc");
  const log = document.getElementById("mscLog");
  const form = document.getElementById("mscForm");
  const input = document.getElementById("mscInput");

  function add(role, text, links) {
    const d = document.createElement("div");
    d.className = "msc-msg " + (role === "user" ? "msc-user" : "msc-bot");
    d.textContent = text;
    if (links && links.length) {
      const row = document.createElement("div");
      row.className = "msc-links";
      links.forEach(function (l) {
        const a = document.createElement("a");
        a.className = "msc-link";
        a.href = l.url;
        a.textContent = l.label;
        row.appendChild(a);
      });
      d.appendChild(row);
    }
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
      const r = getReply(text);
      wait.remove();
      add("bot", r.answer, r.links);
    }, 400);
    input.focus();
  });
})();
</script>
