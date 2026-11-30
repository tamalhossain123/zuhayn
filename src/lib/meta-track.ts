// Meta Pixel + Conversions API event helper.
//
// Every event gets one event_id that is shared by the browser pixel copy
// and the server copy sent to our PHP endpoint (/capi/meta-capi.php), so
// Meta deduplicates the two. user_data (email, phone) is sent ONLY to our
// own endpoint, which hashes it before forwarding to Meta; it never goes
// to the browser pixel.

const API_BASE = process.env.NEXT_PUBLIC_API_BASE ?? "";

declare global {
  interface Window {
    fbq?: (...args: unknown[]) => void;
    trackMetaEvent?: typeof trackMetaEvent;
  }
}

function newEventId(): string {
  if (typeof window !== "undefined" && window.crypto && "randomUUID" in window.crypto) {
    return window.crypto.randomUUID();
  }
  return Date.now() + "-" + Math.random().toString(36).slice(2);
}

export function trackMetaEvent(
  eventName: string,
  params: Record<string, unknown> = {},
  userData: Record<string, string> = {}
): void {
  if (typeof window === "undefined") return;
  const eventId = newEventId();
  if (window.fbq) {
    window.fbq("track", eventName, params, { eventID: eventId });
  }
  fetch(`${API_BASE}/capi/meta-capi.php`, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({
      event_name: eventName,
      event_id: eventId,
      event_source_url: window.location.href,
      custom_data: params,
      user_data: userData,
    }),
    keepalive: true,
  }).catch(() => {
    // The browser pixel already sent. Never block the visitor for tracking.
  });
}

let listenerOn = false;

// Registers the automatic Contact tracking for phone and WhatsApp links,
// so no per-link code is needed anywhere on the site.
export function initMetaTracking(): void {
  if (listenerOn || typeof window === "undefined") return;
  listenerOn = true;
  window.trackMetaEvent = trackMetaEvent;
  document.addEventListener("click", (e) => {
    const a = e.target instanceof Element ? e.target.closest("a") : null;
    if (!a) return;
    const href = a.getAttribute("href") || "";
    if (href.indexOf("tel:") === 0) {
      trackMetaEvent("Contact", { content_name: "Phone Call Click" });
    } else if (href.indexOf("wa.me") > -1 || href.indexOf("api.whatsapp.com") > -1) {
      trackMetaEvent("Contact", { content_name: "WhatsApp Click" });
    }
  });
}
