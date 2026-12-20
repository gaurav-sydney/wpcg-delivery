import { useEffect, useState } from "react";
import { canPrompt, installed, isIos, onInstallChange, promptInstall } from "./install";
import { TabIcon } from "./ui";
import pack from "../../pack/wpcg.json";

/** The add-to-home-screen card: an Install button where the browser offers one, the two iPhone steps, or the
 *  browser-menu line. `lead` is the bigger version shown when someone arrives from the website's "Get the app" bar. */
export function InstallCard({ lead = false, onClose }: { lead?: boolean; onClose?: () => void }) {
  const [, redraw] = useState(0);
  useEffect(() => {
    const off = onInstallChange(() => redraw((n) => n + 1));
    return () => {
      off();
    };
  }, []);
  if (installed()) return null;
  const ios = isIos();
  const prompt = canPrompt();
  return (
    <div className={lead ? "install-card lead" : "install-card"}>
      <span className="action-icon"><TabIcon id="install" /></span>
      <span className="install-text">
        <strong>{lead ? pack.copy.installLead : "Add to your home screen"}</strong>
        {lead ? <span>{pack.copy.installLine}</span> : null}
        {prompt ? null : ios ? (
          <span>In Safari, tap Share, then Add to Home Screen.</span>
        ) : (
          <span>In your browser's menu, choose Install app or Add to Home screen.</span>
        )}
        {prompt ? (
          <button className="install-go" onClick={() => void promptInstall().then((yes) => yes && onClose?.())}>
            Install the app
          </button>
        ) : null}
      </span>
      {onClose ? (
        <button className="install-close" aria-label="Not now" onClick={onClose}>
          ×
        </button>
      ) : null}
    </div>
  );
}
