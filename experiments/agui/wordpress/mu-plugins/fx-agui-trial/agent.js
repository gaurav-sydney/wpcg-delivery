// One agent, many surfaces: a small tool-calling agent that runs in the visitor's browser and speaks AG-UI 1.0.
//
// run(input) takes an AG-UI RunAgentInput ({ threadId, runId, messages, state, resume? }) and yields AG-UI events:
// RUN_STARTED, STATE_SNAPSHOT, then for each model step the streamed text (TEXT_MESSAGE_*), the tool calls it makes
// (TOOL_CALL_START/ARGS/END) and their results (TOOL_CALL_RESULT), state changes (STATE_DELTA), and finally
// MESSAGES_SNAPSHOT and RUN_FINISHED. A tool marked `confirm` is never run by the agent: the run ends with an
// interrupt outcome, and the next run continues from the visitor's answer in `resume`.
//
// Site-agnostic: the tools, the instructions and the model come from the caller (see tools.js for WPCG). Any surface
// that can read these events can show the agent; none of them needs to know how it works.

import { EventType, PROTOCOL_VERSION, event, newId } from "./events.js?v=da2436fff8";

export class BrowserAgent {
  /**
   * :param llm: A model client from llm.js (or the demo model): stream(messages, tools).
   * :param tools: { definitions: [OpenAI function tools], run(name, args, state) -> {result, state?}, confirm: Set,
   *   interrupt(name, args) -> {reason, message} }.
   * :param instructions: (state) -> the system prompt for this run.
   * :param maxSteps: Model calls per run, at most.
   */
  constructor({ llm, tools, instructions, maxSteps = 5 }) {
    this.llm = llm;
    this.tools = tools;
    this.instructions = instructions;
    this.maxSteps = maxSteps;
    // Provider-specific data a tool call must carry back to the model (Gemini's thought signature), by call id.
    this.extras = new Map();
  }

  async *run(input) {
    const { threadId, runId } = input;
    let state = structuredClone(input.state || {});
    const messages = structuredClone(input.messages || []);
    yield event(EventType.RUN_STARTED, { threadId, runId, protocolVersion: PROTOCOL_VERSION });
    yield event(EventType.STATE_SNAPSHOT, { snapshot: state });
    try {
      // Continuing from a confirm: the visitor's answer becomes the result of the tool call that asked.
      for (const answer of input.resume || []) {
        const callId = String(answer.interruptId).replace(/^confirm-/, "");
        const approved = answer.status === "resolved" && answer.payload && answer.payload.approved === true;
        const content = JSON.stringify(approved
          ? { approved: true, done: (answer.payload && answer.payload.done) || "The visitor said yes; the app did it." }
          : { approved: false, note: "The visitor said no or not now. Do not ask again in this reply." });
        const resultId = newId("msg");
        messages.push({ id: resultId, role: "tool", toolCallId: callId, content });
        yield event(EventType.TOOL_CALL_RESULT, { messageId: resultId, toolCallId: callId, content, role: "tool" });
      }
      for (let step = 0; step < this.maxSteps; step += 1) {
        yield event(EventType.STEP_STARTED, { stepName: `model-${step + 1}` });
        const messageId = newId("msg");
        const calls = [];
        let text = "";
        let opened = false;
        const chat = [{ role: "system", content: this.instructions(state) }, ...messages.map((m) => this.toProvider(m))];
        for await (const piece of this.llm.stream(chat, this.tools.definitions)) {
          if (piece.text) {
            if (!opened) {
              opened = true;
              yield event(EventType.TEXT_MESSAGE_START, { messageId, role: "assistant" });
            }
            text += piece.text;
            yield event(EventType.TEXT_MESSAGE_CONTENT, { messageId, delta: piece.text });
          } else if (piece.toolCall) {
            const p = piece.toolCall;
            let call = calls[p.index];
            if (!call) {
              call = calls[p.index] = { id: p.id || newId("call"), name: p.name || "", args: "", started: false };
            }
            call.name = call.name || p.name || "";
            if (p.extra) {
              this.extras.set(call.id, p.extra);
            }
            if (!call.started && call.name) {
              call.started = true;
              yield event(EventType.TOOL_CALL_START, { toolCallId: call.id, toolCallName: call.name, parentMessageId: messageId });
            }
            if (p.args) {
              call.args += p.args;
              if (call.started) {
                yield event(EventType.TOOL_CALL_ARGS, { toolCallId: call.id, delta: p.args });
              }
            }
          }
        }
        if (opened) {
          yield event(EventType.TEXT_MESSAGE_END, { messageId });
        }
        const made = calls.filter((c) => c && c.name);
        for (const call of made) {
          if (!call.started) {
            call.started = true;
            yield event(EventType.TOOL_CALL_START, { toolCallId: call.id, toolCallName: call.name, parentMessageId: messageId });
          }
          yield event(EventType.TOOL_CALL_END, { toolCallId: call.id });
        }
        const assistant = { id: messageId, role: "assistant" };
        if (text) {
          assistant.content = text;
        }
        if (made.length) {
          assistant.toolCalls = made.map((c) => ({ id: c.id, type: "function", function: { name: c.name, arguments: c.args || "{}" } }));
        }
        if (text || made.length) {
          messages.push(assistant);
        }
        yield event(EventType.STEP_FINISHED, { stepName: `model-${step + 1}` });
        if (!made.length) {
          break;
        }
        const interrupts = [];
        for (const call of made) {
          let args = {};
          try {
            args = call.args ? JSON.parse(call.args) : {};
          } catch {
            args = null;
          }
          if (args && this.tools.confirm.has(call.name)) {
            const ask = this.tools.interrupt(call.name, args, state);
            interrupts.push({ id: `confirm-${call.id}`, reason: ask.reason, message: ask.message, toolCallId: call.id,
              responseSchema: { type: "object", properties: { approved: { type: "boolean" } }, required: ["approved"] } });
            continue;
          }
          let content;
          if (!args) {
            content = JSON.stringify({ ok: false, error: "The arguments were not valid JSON. Try again." });
          } else {
            try {
              const out = await this.tools.run(call.name, args, state);
              content = JSON.stringify(out.result);
              if (out.delta && out.delta.length) {
                yield event(EventType.STATE_DELTA, { delta: out.delta });
              }
              if (out.state) {
                state = out.state;
              }
            } catch (error) {
              content = JSON.stringify({ ok: false, error: String(error && error.message ? error.message : error).slice(0, 200) });
            }
          }
          const resultId = newId("msg");
          messages.push({ id: resultId, role: "tool", toolCallId: call.id, content });
          yield event(EventType.TOOL_CALL_RESULT, { messageId: resultId, toolCallId: call.id, content, role: "tool" });
        }
        if (interrupts.length) {
          yield event(EventType.MESSAGES_SNAPSHOT, { messages });
          yield event(EventType.RUN_FINISHED, { threadId, runId, outcome: { type: "interrupt", interrupts } });
          return;
        }
      }
      yield event(EventType.MESSAGES_SNAPSHOT, { messages });
      yield event(EventType.RUN_FINISHED, { threadId, runId, outcome: { type: "success" } });
    } catch (error) {
      yield event(EventType.RUN_ERROR, { message: String(error && error.message ? error.message : error).slice(0, 300), code: "agent_error" });
    }
  }

  /** An AG-UI message in the provider's chat format. */
  toProvider(m) {
    if (m.role === "tool") {
      return { role: "tool", tool_call_id: m.toolCallId, content: String(m.content ?? "") };
    }
    if (m.role === "assistant") {
      const out = { role: "assistant", content: m.content || "" };
      if (m.toolCalls && m.toolCalls.length) {
        out.tool_calls = m.toolCalls.map((c) => {
          const extra = this.extras.get(c.id);
          return { id: c.id, type: "function", function: { name: c.function.name, arguments: c.function.arguments }, ...(extra ? { extra_content: extra } : {}) };
        });
      }
      return out;
    }
    return { role: m.role === "developer" ? "system" : m.role, content: typeof m.content === "string" ? m.content : JSON.stringify(m.content) };
  }
}
