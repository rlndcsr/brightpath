"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from "react";
import { UnsavedChangesDialog } from "@/components/ui/Dialog";

/**
 * Unsaved-changes protection for application-controlled navigation (FR-108 as clarified by D-TECH.11;
 * contracts/ui-routes.md §3.1 and §3.2; research R20, M-7, M-8).
 *
 * - One context holds the dirty state (a page registers while it holds unsaved input) and the pending destination.
 * - `GuardedLink`: `next/link` whose `onNavigate` cancels the navigation while dirty and opens the dialog.
 * - `guardedNavigate(action)`: programmatic navigation after a user action (including Sign Out). Runs at once when
 *   nothing is dirty; otherwise the dialog asks first.
 * - `forceNavigate(href)`: forced redirects (session expired, account not active, Coach state change). Clears the
 *   dirty state and replaces the route at once: never blocked or delayed, and no dialog (security precedence).
 *   The unsaved input lives only in the unmounted page's memory, never in Web Storage, so it is not shown again.
 * - `beforeunload` is registered only while dirty (reload, tab close, address bar, leaving the application); the
 *   browser decides whether to show its native warning.
 * - Browser Back and Forward between client-side routes are not intercepted, and history is never manipulated.
 *
 * Outside the provider (the public site), links and actions behave like plain ones.
 */

export type UnsavedGuard = {
  /** Saves the unsaved changes. Resolves true only after the backend confirmed the save; on failure the page shows its own message. */
  save: () => Promise<boolean>;
  /** Discards only the unsaved changes (back to the last saved values). */
  discard: () => void;
};

type Navigation = () => void | Promise<void>;

type BlockerValue = {
  isDirty: () => boolean;
  guardedNavigate: (action: Navigation) => void;
  forceNavigate: (href: string) => void;
  register: (guard: React.RefObject<UnsavedGuard>) => () => void;
};

const Context = createContext<BlockerValue | null>(null);

export function NavigationBlockerProvider({ children }: { children: React.ReactNode }) {
  const router = useRouter();
  const active = useRef<{ token: number; guard: React.RefObject<UnsavedGuard> } | null>(null);
  const tokens = useRef(0);
  const [dirty, setDirty] = useState(false);
  const [pending, setPending] = useState<Navigation | null>(null);
  const [saving, setSaving] = useState(false);

  const register = useCallback((guard: React.RefObject<UnsavedGuard>) => {
    const token = ++tokens.current;
    active.current = { token, guard };
    setDirty(true);
    return () => {
      if (active.current?.token !== token) return;
      active.current = null;
      setDirty(false);
    };
  }, []);

  const clear = useCallback(() => {
    active.current = null;
    setDirty(false);
  }, []);

  const isDirty = useCallback(() => active.current !== null, []);

  const guardedNavigate = useCallback((action: Navigation) => {
    if (!active.current) {
      void action();
      return;
    }
    setPending(() => action);
  }, []);

  const forceNavigate = useCallback(
    (href: string) => {
      clear();
      setPending(null);
      setSaving(false);
      router.replace(href);
    },
    [clear, router],
  );

  useEffect(() => {
    if (!dirty) return;
    const onBeforeUnload = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      // Older browsers need a return value to show their native warning; the text is never displayed.
      event.returnValue = "";
    };
    window.addEventListener("beforeunload", onBeforeUnload);
    return () => window.removeEventListener("beforeunload", onBeforeUnload);
  }, [dirty]);

  function leave() {
    const action = pending;
    const guard = active.current?.guard.current;
    clear();
    setPending(null);
    guard?.discard();
    if (action) void action();
  }

  async function saveAndExit() {
    const action = pending;
    const guard = active.current?.guard.current;
    if (!guard) return leave();
    setSaving(true);
    let saved = false;
    try {
      saved = await guard.save();
    } catch {
      saved = false;
    }
    setSaving(false);
    setPending(null);
    // A failed save keeps the user on the page with their input; the page shows the failure message.
    if (saved) {
      clear();
      if (action) void action();
    }
  }

  const value = useMemo<BlockerValue>(
    () => ({ isDirty, guardedNavigate, forceNavigate, register }),
    [isDirty, guardedNavigate, forceNavigate, register],
  );

  return (
    <Context value={value}>
      {children}
      <UnsavedChangesDialog open={pending !== null} saving={saving} onStay={() => setPending(null)} onLeave={leave} onSaveAndExit={() => void saveAndExit()} />
    </Context>
  );
}

/** Navigation helpers. Outside the provider, `guardedNavigate` runs at once and `forceNavigate` replaces the route. */
export function useNavigation(): Pick<BlockerValue, "isDirty" | "guardedNavigate" | "forceNavigate"> {
  const context = useContext(Context);
  const router = useRouter();
  return useMemo(
    () =>
      context ?? {
        isDirty: () => false,
        guardedNavigate: (action: Navigation) => void action(),
        forceNavigate: (href: string) => router.replace(href),
      },
    [context, router],
  );
}

/**
 * Registers the calling page as dirty while `dirty` is true. `guard.save` backs the dialog's Save and exit and
 * `guard.discard` its Leave without saving; the latest functions are always used.
 */
export function useUnsavedChanges(dirty: boolean, guard: UnsavedGuard) {
  const register = useContext(Context)?.register;
  const latest = useRef(guard);
  useEffect(() => {
    latest.current = guard;
  });
  useEffect(() => {
    if (!dirty || !register) return;
    return register(latest);
  }, [dirty, register]);
}

type GuardedLinkProps = Omit<React.ComponentProps<typeof Link>, "href"> & { href: string };

/** `next/link` that asks before leaving unsaved changes (application-controlled navigation, FR-108). */
export function GuardedLink({ href, replace, onNavigate, ...rest }: GuardedLinkProps) {
  const context = useContext(Context);
  const router = useRouter();
  return (
    <Link
      {...rest}
      href={href}
      replace={replace}
      onNavigate={(event) => {
        if (!context?.isDirty()) return onNavigate?.(event);
        event.preventDefault();
        context.guardedNavigate(() => (replace ? router.replace(href) : router.push(href)));
      }}
    />
  );
}
