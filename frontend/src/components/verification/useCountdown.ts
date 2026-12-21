"use client";

import { useCallback, useEffect, useState } from "react";

/**
 * A wait counted down in whole seconds (Feature 003: cooldowns and retry-after waits). The end time is fixed when the
 * wait starts, so the countdown is never shorter than the server's value; the displayed number is rounded up. It only
 * counts: nothing is ever retried automatically.
 */
export function useCountdown(initialSeconds = 0) {
  const [state, setState] = useState(() => {
    const now = performance.now();
    return { now, endsAt: initialSeconds > 0 ? now + initialSeconds * 1000 : 0 };
  });

  const start = useCallback((seconds: number) => {
    const now = performance.now();
    setState({ now, endsAt: now + Math.max(0, seconds) * 1000 });
  }, []);

  const active = state.endsAt > state.now;

  useEffect(() => {
    if (!active) return;
    const id = setInterval(() => setState((previous) => ({ ...previous, now: performance.now() })), 500);
    return () => clearInterval(id);
  }, [active, state.endsAt]);

  return { remaining: active ? Math.ceil((state.endsAt - state.now) / 1000) : 0, start };
}

/** "45s" for short waits, whole minutes (rounded up) for long ones such as the hourly limit. */
export function formatWait(seconds: number): string {
  return seconds < 120 ? `${seconds}s` : `${Math.ceil(seconds / 60)} min`;
}
