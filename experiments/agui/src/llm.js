// The model call: one OpenAI-compatible chat completion, streamed (stream: true), with tools. Works with the
// providers the WPCG chatbot already supports with a visitor's own key: Anthropic's compatible endpoint, OpenAI,
// OpenRouter, Google AI Studio and Groq. The key is the visitor's, read from this browser; no server is involved.

export const PROVIDERS = [
  { id: "anthropic", label: "Anthropic", prefixes: ["sk-ant-"], baseUrl: "https://api.anthropic.com/v1", model: "claude-haiku-5-5" },
  { id: "openrouter", label: "OpenRouter", prefixes: ["sk-or-"], baseUrl: "https://openrouter.ai/api/v1", model: "anthropic/claude-haiku-5.5" },
  { id: "google", label: "Google AI Studio", prefixes: ["AIza", "AQ."], baseUrl: "https://generativelanguage.googleapis.com/v1beta/openai", model: "gemini-3.8-flash" },
  { id: "groq", label: "Groq", prefixes: ["gsk_"], baseUrl: "https://api.groq.com/openai/v1", model: "openai/gpt-oss-120b" },
  { id: "openai", label: "OpenAI", prefixes: ["sk-"], baseUrl: "https://api.openai.com/v1", model: "gpt-5.5" },
];

/** The provider a key belongs to, by its prefix (longest match wins), or null. */
export function providerFor(key) {
  const k = String(key || "").trim();
  let best = null;
  let length = 0;
  for (const p of PROVIDERS) {
    for (const prefix of p.prefixes) {
      if (k.startsWith(prefix) && prefix.length > length) {
        best = p;
        length = prefix.length;
      }
    }
  }
  return best;
}

/**
 * Parse a server-sent-events body into JSON chunks ("data: {...}" lines; "[DONE]" ends it).
 */
export async function* sseChunks(body) {
  const reader = body.getReader();
  const decoder = new TextDecoder();
  let buffer = "";
  for (;;) {
    const { value, done } = await reader.read();
    buffer += decoder.decode(value || new Uint8Array(), { stream: !done });
    let cut;
    while ((cut = buffer.indexOf("\n")) >= 0) {
      const line = buffer.slice(0, cut).trim();
      buffer = buffer.slice(cut + 1);
      if (!line.startsWith("data:")) {
        continue;
      }
      const data = line.slice(5).trim();
      if (data === "[DONE]") {
        return;
      }
      try {
        yield JSON.parse(data);
      } catch {
        // A keep-alive or a broken line: skip it.
      }
    }
    if (done) {
      return;
    }
  }
}

/**
 * A model client for one visitor setup: { key, baseUrl?, model? }.
 *
 * stream(messages, tools) yields { text } pieces and { toolCall: { index, id?, name?, args? } } pieces as they
 * arrive, then { done: { finishReason, usage } }.
 */
export function openAiCompatible({ key, baseUrl, model, maxTokens = 700, fetchImpl = globalThis.fetch?.bind(globalThis), timeoutMs = 45000 }) {
  const provider = providerFor(key);
  const url = String(baseUrl || (provider && provider.baseUrl) || "").replace(/\/$/, "");
  const chosen = model || (provider && provider.model) || "";
  return {
    label: `${provider ? provider.label : new URL(url).host}, ${chosen}`,
    model: chosen,
    async *stream(messages, tools) {
      if (!url || !chosen) {
        throw new Error("No AI provider or model is set.");
      }
      const headers = { "Content-Type": "application/json", Authorization: `Bearer ${key}` };
      if (url.includes("api.anthropic.com")) {
        headers["anthropic-dangerous-direct-browser-access"] = "true";
      }
      const abort = new AbortController();
      const timer = setTimeout(() => abort.abort(), timeoutMs);
      try {
        const resp = await fetchImpl(`${url}/chat/completions`, {
          method: "POST",
          headers,
          signal: abort.signal,
          body: JSON.stringify({ model: chosen, max_tokens: maxTokens, stream: true, messages, tools, tool_choice: "auto" }),
        });
        if (!resp.ok) {
          const detail = (await resp.text().catch(() => "")).replace(/\s+/g, " ").slice(0, 200);
          throw new Error(`The AI provider answered HTTP ${resp.status}. ${detail}`);
        }
        let finishReason = null;
        let usage = null;
        // Calls that arrive with no index (Gemini) are told apart by a new id.
        const ids = [];
        for await (const chunk of sseChunks(resp.body)) {
          usage = chunk.usage || usage;
          const choice = (chunk.choices || [])[0];
          if (!choice) {
            continue;
          }
          finishReason = choice.finish_reason || finishReason;
          const delta = choice.delta || {};
          if (typeof delta.content === "string" && delta.content) {
            yield { text: delta.content };
          }
          for (const call of delta.tool_calls || []) {
            let index = typeof call.index === "number" ? call.index : null;
            if (index === null) {
              index = call.id && !ids.includes(call.id) ? ids.length : Math.max(0, ids.length - 1);
            }
            if (call.id && !ids.includes(call.id)) {
              ids[index] = call.id;
            }
            yield { toolCall: { index, id: call.id || undefined, name: call.function?.name || undefined, args: call.function?.arguments || "", extra: call.extra_content } };
          }
        }
        yield { done: { finishReason, usage } };
      } finally {
        clearTimeout(timer);
      }
    },
  };
}
