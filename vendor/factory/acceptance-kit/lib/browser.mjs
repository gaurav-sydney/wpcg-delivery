// Find a browser for the run: the shared VPS browser server first (FE-153, factory/vps/browser), then a local
// Chromium named by CHROME or FRACTEDGE_PW_EXECUTABLE. With neither, browser steps report not_run.

/**
 * :param env: the environment (process.env).
 * :return: {browser, label} with browser null when none is available.
 */
export async function openBrowser(env = process.env) {
  let chromium;
  try {
    ({ chromium } = await import("playwright-core"));
  } catch {
    return { browser: null, label: "none (playwright-core is not installed: run npm ci in the kit folder)" };
  }
  if (env.FRACTEDGE_PW_WS_ENDPOINT) {
    try {
      const browser = await chromium.connect(env.FRACTEDGE_PW_WS_ENDPOINT, { timeout: 15000 });
      return { browser, label: "shared VPS browser server" };
    } catch (e) {
      return { browser: null, label: `none (the browser server did not answer: ${String(e.message).split("\n")[0]})` };
    }
  }
  const executablePath = env.FRACTEDGE_PW_EXECUTABLE || env.CHROME;
  if (executablePath) {
    try {
      const browser = await chromium.launch({ executablePath, headless: true, chromiumSandbox: env.FRACTEDGE_PW_SANDBOX === "1" });
      return { browser, label: `local Chromium (${executablePath})` };
    } catch (e) {
      return { browser: null, label: `none (Chromium did not start: ${String(e.message).split("\n")[0]})` };
    }
  }
  return { browser: null, label: "none (no FRACTEDGE_PW_WS_ENDPOINT or CHROME)" };
}
