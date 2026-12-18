// AGUI-10: a real provider's streamed reply (OpenAI-style server-sent events, as Anthropic, OpenAI, OpenRouter, Groq
// and Google send it) becomes valid AG-UI events. The provider is mocked; no key or network is used.
import assert from "node:assert/strict";
import { test } from "node:test";
import { EventSchema } from "@ag-ui/core/schemas";

import { BrowserAgent } from "../src/agent.js";
import { EventType, ThreadStore } from "../src/events.js";
import { openAiCompatible } from "../src/llm.js";

function sse(chunks) {
  const text = chunks.map((c) => `data: ${JSON.stringify(c)}\n\n`).join("") + "data: [DONE]\n\n";
  return new Response(new ReadableStream({ start(c) { c.enqueue(new TextEncoder().encode(text)); c.close(); } }), { status: 200 });
}

test("AGUI-10: a provider's streamed tool call and text become AG-UI events, with the key sent only to that provider", async () => {
  const calls = [];
  const replies = [
    [
      { choices: [{ delta: { tool_calls: [{ index: 0, id: "call_1", function: { name: "lookup", arguments: "" } }] } }] },
      { choices: [{ delta: { tool_calls: [{ index: 0, function: { arguments: "{\"q\":\"mar" } }] } }] },
      { choices: [{ delta: { tool_calls: [{ index: 0, function: { arguments: "ket\"}" } }] }, finish_reason: "tool_calls" }] },
    ],
    [
      { choices: [{ delta: { content: "The market is " } }] },
      { choices: [{ delta: { content: "on Friday." }, finish_reason: "stop" }] },
    ],
  ];
  const fetchImpl = async (url, init) => {
    calls.push({ url, auth: init.headers.Authorization, browser: init.headers["anthropic-dangerous-direct-browser-access"], body: JSON.parse(init.body) });
    return sse(replies[calls.length - 1]);
  };
  const llm = openAiCompatible({ key: "sk-ant-test", fetchImpl });
  const tools = {
    definitions: [{ type: "function", function: { name: "lookup", description: "x", parameters: { type: "object", properties: { q: { type: "string" } } } } }],
    run: async (name, args) => ({ result: { found: args.q } }),
    confirm: new Set(),
  };
  const agent = new BrowserAgent({ llm, tools, instructions: () => "Be brief." });
  const store = new ThreadStore({ surface: "site", focus: null, shown: [] });
  const events = [];
  for await (const e of agent.run(store.userInput("When is the market?"))) {
    events.push(e);
  }
  for (const e of events) {
    assert.ok(EventSchema.safeParse(e).success, `${e.type} valid`);
  }
  assert.equal(calls[0].url, "https://api.anthropic.com/v1/chat/completions");
  assert.equal(calls[0].auth, "Bearer sk-ant-test");
  assert.equal(calls[0].browser, "true");
  assert.equal(calls[0].body.stream, true);
  assert.equal(events.filter((e) => e.type === EventType.TOOL_CALL_ARGS).map((e) => e.delta).join(""), "{\"q\":\"market\"}");
  assert.match(events.find((e) => e.type === EventType.TOOL_CALL_RESULT).content, /market/);
  // The second call sends the tool result back to the model in the provider's format.
  const sent = calls[1].body.messages;
  assert.equal(sent.at(-1).role, "tool");
  assert.equal(sent.at(-1).tool_call_id, "call_1");
  assert.equal(sent.at(-2).tool_calls[0].function.name, "lookup");
  assert.equal(events.filter((e) => e.type === EventType.TEXT_MESSAGE_CONTENT).map((e) => e.delta).join(""), "The market is on Friday.");
  assert.equal(events.at(-1).outcome.type, "success");
});
