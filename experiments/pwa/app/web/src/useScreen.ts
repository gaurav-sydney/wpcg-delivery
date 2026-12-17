import { useEffect, useState } from "react";
import { onScreenChange, screens } from "./data";

export function useScreen<T>(name: string): { data: T | null; error: string | null } {
  const [data, setData] = useState<T | null>(null);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    let live = true;
    screens
      .open(name)
      .then((d) => live && setData(d as T))
      .catch(() => live && setError("This needs a connection the first time. Try again when you're online."));
    const off = onScreenChange((s, d) => s === name && live && setData(d as T));
    return () => {
      live = false;
      off();
    };
  }, [name]);
  return { data, error };
}
