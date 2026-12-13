(() => {
  const endpoint = "delivery_chat_api.php";
  const refreshInterval = 5000;

  function setStatus(panel, message, isError = false) {
    const status = panel.querySelector("[data-chat-status]");
    if (!status) return;
    status.textContent = message;
    status.classList.toggle("is-error", isError);
  }

  function appendMessage(panel, message) {
    const list = panel.querySelector("[data-chat-messages]");
    if (!list) return;
    const wasAtBottom = list.scrollHeight - list.scrollTop - list.clientHeight < 48;
    const item = document.createElement("li");
    item.className = `delivery-chat-message${message.is_mine ? " is-mine" : ""}`;

    const metadata = document.createElement("div");
    metadata.className = "delivery-chat-message-meta";
    const sender = document.createElement("strong");
    sender.textContent = message.is_mine ? "You" : String(message.sender_name || "Delivery partner");
    const time = document.createElement("time");
    time.textContent = String(message.created_at || "");
    metadata.append(sender, time);

    const content = document.createElement("p");
    content.textContent = String(message.message_text || "");
    item.append(metadata, content);
    list.append(item);
    if (wasAtBottom) list.scrollTop = list.scrollHeight;
  }

  async function refreshPanel(panel) {
    if (panel.dataset.chatLoading === "true" || !document.contains(panel)) return;
    const orderId = Number(panel.dataset.orderId);
    if (!Number.isSafeInteger(orderId) || orderId < 1) {
      setStatus(panel, "This chat is unavailable because the order code is invalid.", true);
      return;
    }

    panel.dataset.chatLoading = "true";
    try {
      const afterId = Number(panel.dataset.lastMessageId || 0);
      const response = await fetch(
        `${endpoint}?order_id=${encodeURIComponent(orderId)}&after_id=${encodeURIComponent(afterId)}`,
        { credentials: "same-origin", headers: { Accept: "application/json" } }
      );
      const data = await response.json();
      if (!response.ok) throw new Error(data.message || "Could not load delivery chat.");
      if (!Array.isArray(data.messages) || typeof data.csrf_token !== "string") {
        throw new Error("The delivery chat response was incomplete.");
      }

      panel.dataset.csrfToken = data.csrf_token;
      const form = panel.querySelector("[data-delivery-chat-form]");
      const sendButton = form?.querySelector('button[type="submit"]');
      if (sendButton) sendButton.disabled = false;

      for (const message of data.messages) {
        const messageId = Number(message.message_id);
        if (!Number.isSafeInteger(messageId) || messageId < 1) continue;
        if (messageId <= Number(panel.dataset.lastMessageId || 0)) continue;
        appendMessage(panel, message);
        panel.dataset.lastMessageId = String(messageId);
      }

      const list = panel.querySelector("[data-chat-messages]");
      setStatus(panel, list?.childElementCount ? "Messages refresh automatically." : "No messages yet. Send a message to start the conversation.");
    } catch (error) {
      setStatus(panel, error instanceof Error ? error.message : "Could not load delivery chat.", true);
    } finally {
      delete panel.dataset.chatLoading;
    }
  }

  function initializeDeliveryChats(root = document) {
    const panels = [];
    if (root instanceof Element && root.matches("[data-delivery-chat]")) panels.push(root);
    if (root.querySelectorAll) panels.push(...root.querySelectorAll("[data-delivery-chat]"));
    panels.forEach(panel => {
      if (panel.dataset.chatInitialized === "true") return;
      panel.dataset.chatInitialized = "true";
      refreshPanel(panel);
    });
  }

  document.addEventListener("submit", async event => {
    const form = event.target.closest("[data-delivery-chat-form]");
    if (!form) return;
    event.preventDefault();

    const panel = form.closest("[data-delivery-chat]");
    const input = form.querySelector("[data-chat-input]");
    const sendButton = form.querySelector('button[type="submit"]');
    const message = input?.value.trim() || "";
    if (!panel || !input || !sendButton) return;
    if (!message) {
      input.focus();
      setStatus(panel, "Write a message before sending.", true);
      return;
    }
    if (!panel.dataset.csrfToken) {
      setStatus(panel, "Chat is still connecting. Try again in a moment.", true);
      await refreshPanel(panel);
      return;
    }

    sendButton.disabled = true;
    sendButton.textContent = "Sending...";
    try {
      const response = await fetch(endpoint, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({
          action: "send",
          order_id: Number(panel.dataset.orderId),
          message,
          csrf_token: panel.dataset.csrfToken
        })
      });
      const data = await response.json();
      if (!response.ok) throw new Error(data.message || "Could not send your message.");
      input.value = "";
      if (typeof data.csrf_token === "string") panel.dataset.csrfToken = data.csrf_token;
      setStatus(panel, "Message sent.");
      await refreshPanel(panel);
    } catch (error) {
      setStatus(panel, error instanceof Error ? error.message : "Could not send your message.", true);
    } finally {
      sendButton.textContent = "Send";
      sendButton.disabled = false;
    }
  });

  window.initializeDeliveryChats = initializeDeliveryChats;
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => initializeDeliveryChats());
  } else {
    initializeDeliveryChats();
  }

  window.setInterval(() => {
    if (document.hidden) return;
    initializeDeliveryChats();
    document.querySelectorAll("[data-delivery-chat]").forEach(panel => refreshPanel(panel));
  }, refreshInterval);
})();
