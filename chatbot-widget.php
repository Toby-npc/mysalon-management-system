<!-- MySalon chat widget. Include with:  <?php include "chatbot-widget.php"; ?>  -->
<style>
  .msc {
    --msc-ink: #1f2a28;          /* text + header */
    --msc-accent: #2f4f4a;       /* change to match your site's button colour */
    --msc-paper: #f6f1e5;        /* same cream as your hero panel */
    --msc-line: rgba(31, 42, 40, 0.18);
    position: fixed; right: 20px; bottom: 20px; z-index: 1000;
    font-family: "IBM Plex Sans", system-ui, sans-serif;
  }
  .msc-toggle {
    background: var(--msc-accent); color: #fff; border: 0; cursor: pointer;
    padding: 12px 20px; border-radius: 999px; font: 500 15px "IBM Plex Sans", sans-serif;
    box-shadow: 0 4px 14px rgba(0,0,0,.2);
  }
  .msc-panel {
    display: none; flex-direction: column; width: 340px; max-width: calc(100vw - 40px);
    height: 460px; max-height: calc(100vh - 100px);
    background: var(--msc-paper); border: 1px solid var(--msc-line);
    border-radius: 14px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,.25);
  }
  .msc.open .msc-panel { display: flex; }
  .msc.open .msc-toggle { display: none; }
  .msc-head {
    background: var(--msc-ink); color: #fff; padding: 12px 14px;
    display: flex; justify-content: space-between; align-items: center;
    font: 500 18px "Fraunces", Georgia, serif;
  }
  .msc-head small { display: block; font: 400 12px "IBM Plex Sans", sans-serif; opacity: .75; }
  .msc-close { background: none; border: 0; color: #fff; font-size: 22px; cursor: pointer; line-height: 1; }
  .msc-log { flex: 1; overflow-y: auto; padding: 12px; display: flex; flex-direction: column; gap: 8px; }
  .msc-msg { max-width: 85%; padding: 9px 12px; border-radius: 12px; font-size: 14px; line-height: 1.45; white-space: pre-wrap; }
  .msc-bot  { background: #fff; color: var(--msc-ink); border: 1px solid var(--msc-line); align-self: flex-start; }
  .msc-user { background: var(--msc-accent); color: #fff; align-self: flex-end; }
  .msc-form { display: flex; gap: 6px; padding: 10px; border-top: 1px solid var(--msc-line); }
  .msc-form input {
    flex: 1; padding: 9px 10px; border: 1px solid var(--msc-line); border-radius: 8px;
    font: 14px "IBM Plex Sans", sans-serif; background: #fff;
  }
  .msc-form button {
    background: var(--msc-accent); color: #fff; border: 0; border-radius: 8px;
    padding: 0 14px; cursor: pointer; font: 500 14px "IBM Plex Sans", sans-serif;
  }
  .msc button:focus-visible, .msc input:focus-visible { outline: 2px solid var(--msc-accent); outline-offset: 2px; }
  .msc-form button:disabled { opacity: .6; cursor: wait; }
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
  const box = document.getElementById("msc");
  const log = document.getElementById("mscLog");
  const form = document.getElementById("mscForm");
  const input = document.getElementById("mscInput");
  const send = document.getElementById("mscSend");
  const history = [];

  function add(role, text) {
    const d = document.createElement("div");
    d.className = "msc-msg " + (role === "user" ? "msc-user" : "msc-bot");
    d.textContent = text;            // textContent: safe against HTML injection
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

  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    const text = input.value.trim();
    if (!text) return;
    input.value = "";
    add("user", text);
    history.push({ role: "user", content: text });
    send.disabled = true;
    const wait = add("bot", "Typing...");

    try {
      const res = await fetch("chat.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ messages: history })
      });
      const data = await res.json();
      wait.textContent = data.reply;
      history.push({ role: "assistant", content: data.reply });
    } catch (err) {
      wait.textContent = "Connection problem. Please try again.";
    }
    send.disabled = false;
    input.focus();
  });
})();
</script>
