// AG-UI 1.0 event names and small helpers (https://docs.ag-ui.com). Plain JS, no dependency: the event shapes follow
// @ag-ui/core 1.0.5, and the tests check every event this module's agent emits against that package's own schemas.

export const PROTOCOL_VERSION = "1.0";

export const EventType = Object.freeze({
  RUN_STARTED: "RUN_STARTED",
  RUN_FINISHED: "RUN_FINISHED",
  RUN_ERROR: "RUN_ERROR",
  STEP_STARTED: "STEP_STARTED",
  STEP_FINISHED: "STEP_FINISHED",
  TEXT_MESSAGE_START: "TEXT_MESSAGE_START",
  TEXT_MESSAGE_CONTENT: "TEXT_MESSAGE_CONTENT",
  TEXT_MESSAGE_END: "TEXT_MESSAGE_END",
  TOOL_CALL_START: "TOOL_CALL_START",
  TOOL_CALL_ARGS: "TOOL_CALL_ARGS",
  TOOL_CALL_END: "TOOL_CALL_END",
  TOOL_CALL_RESULT: "TOOL_CALL_RESULT",
  STATE_SNAPSHOT: "STATE_SNAPSHOT",
  STATE_DELTA: "STATE_DELTA",
  MESSAGES_SNAPSHOT: "MESSAGES_SNAPSHOT",
  CUSTOM: "CUSTOM",
});

let counter = 0;

/** A short unique id with a prefix ("run-…", "msg-…"). */
export function newId(prefix) {
  counter += 1;
  const random = Math.random().toString(36).slice(2, 8);
  return `${prefix}-${Date.now().toString(36)}${counter.toString(36)}${random}`;
}

/** Stamp an event with its type and time. */
export function event(type, fields = {}) {
  return { type, timestamp: Date.now(), ...fields };
}

/**
 * Apply an RFC 6902 JSON Patch (add, replace, remove only: the operations this agent emits) to a copy of `doc`.
 */
export function applyPatch(doc, ops) {
  const out = structuredClone(doc ?? {});
  for (const op of ops || []) {
    const parts = String(op.path || "").split("/").slice(1).map((p) => p.replace(/~1/g, "/").replace(/~0/g, "~"));
    if (!parts.length) {
      continue;
    }
    let target = out;
    for (const key of parts.slice(0, -1)) {
      if (target[key] === undefined || target[key] === null || typeof target[key] !== "object") {
        target[key] = {};
      }
      target = target[key];
    }
    const last = parts[parts.length - 1];
    if (op.op === "remove") {
      if (Array.isArray(target)) {
        target.splice(Number(last), 1);
      } else {
        delete target[last];
      }
    } else if (op.op === "add" && Array.isArray(target)) {
      target.splice(last === "-" ? target.length : Number(last), 0, structuredClone(op.value));
    } else if (op.op === "add" || op.op === "replace") {
      target[last] = structuredClone(op.value);
    }
  }
  return out;
}

/**
 * Keeps a thread's messages and state from the events of its runs, as an AG-UI client does. MESSAGES_SNAPSHOT and
 * STATE_SNAPSHOT replace; STATE_DELTA patches.
 */
export class ThreadStore {
  constructor(state = {}) {
    this.threadId = newId("thread");
    this.messages = [];
    this.state = structuredClone(state);
  }

  apply(evt) {
    if (evt.type === EventType.MESSAGES_SNAPSHOT) {
      this.messages = structuredClone(evt.messages);
    } else if (evt.type === EventType.STATE_SNAPSHOT) {
      this.state = structuredClone(evt.snapshot);
    } else if (evt.type === EventType.STATE_DELTA) {
      this.state = applyPatch(this.state, evt.delta);
    }
  }

  /** Add the visitor's message and return the input for the next run. */
  userInput(text, extra = {}) {
    this.messages.push({ id: newId("msg"), role: "user", content: text });
    return this.input(extra);
  }

  input(extra = {}) {
    return { threadId: this.threadId, runId: newId("run"), state: structuredClone(this.state), messages: structuredClone(this.messages), tools: [], context: [], ...extra };
  }
}
