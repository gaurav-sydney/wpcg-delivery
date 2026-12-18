// The folder the app is served from: "/app/" on the WordPress site, "/" at a site root. Always ends with "/".
export const BASE = (((import.meta as { env?: { BASE_URL?: string } }).env?.BASE_URL) || "/").replace(/\/?$/, "/");

/** A path in the app's folder: at("api/index") -> "/app/api/index". */
export const at = (path: string) => BASE + path.replace(/^\//, "");
