"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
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
 * - While a save is already in flight (`guard.inFlight`), the dialog says so instead: it continues when the save finishes,
 *   and never offers to save or discard what has already been sent.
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
  /** The save that is already on its way, if any. It never rejects. */
  inFlight?: () => Promise<SaveOutcome> | null;
  /** Whether the page holds input that was entered after that save was sent. */
  hasNewer?: () => boolean;
  /** Moves focus to the page's own explanation after a failed save closed the dialog. */
  focusProblem?: () => void;
};

/** `changed`: saved, but the page holds newer input that is not. */
export type SaveOutcome = "saved" | "changed" | "failed";

type Navigation = () => void | Promise<void>;

type BlockerValue = {
  isDirty: () => boolean;
  /** Whether a navigation is waiting for a save in flight. The page must then not navigate on its own. */
  isWaiting: () => boolean;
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
  const [waiting, setWaiting] = useState<false | "sent" | "newer">(false);
  /** The current wait for a save in flight; 0 while there is none, so a late result is ignored. */
  const wait = useRef(0);
  const waits = useRef(0);
  const pathname = usePathname();
  const [path, setPath] = useState(pathname);
  const visit = useRef(0);

  // Browser Back or Forward while the dialog is open: the question belongs to the page that is gone (state is adjusted
  // during render, not in an effect), and a save that finishes later must not navigate from the new page.
  if (path !== pathname) {
    setPath(pathname);
    setPending(null);
    setWaiting(false);
  }
  useEffect(() => {
    wait.current = 0;
    visit.current += 1;
  }, [pathname]);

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
  const isWaiting = useCallback(() => wait.current !== 0, []);
  const stopWaiting = useCallback(() => {
    wait.current = 0;
    setWaiting(false);
  }, []);

  /** Closes the dialog after a failed save. The page keeps the input and explains the failure. */
  const failedGuard = useRef<React.RefObject<UnsavedGuard> | null>(null);
  const stayAfterFailure = useCallback((guard: React.RefObject<UnsavedGuard>) => {
    failedGuard.current = guard;
    setPending(null);
  }, []);
  // Runs after the dialog's own effect, which closes it and returns focus to its opener.
  useEffect(() => {
    if (pending || !failedGuard.current) return;
    const guard = failedGuard.current;
    failedGuard.current = null;
    guard.current?.focusProblem?.();
  }, [pending]);

  const guardedNavigate = useCallback(
    (action: Navigation) => {
      if (!active.current) {
        void action();
        return;
      }
      setPending(() => action);
      const { guard } = active.current;
      const flight = guard.current?.inFlight?.();
      if (!flight) return;
      const id = ++waits.current;
      wait.current = id;
      setWaiting(guard.current?.hasNewer?.() ? "newer" : "sent");
      void flight.then((outcome) => {
        if (wait.current !== id) return;
        stopWaiting();
        // Newer input is still unsaved: the same dialog now asks the usual question.
        if (outcome === "changed") return;
        if (outcome === "failed") return stayAfterFailure(guard);
        clear();
        setPending(null);
        void action();
      });
    },
    [clear, stayAfterFailure, stopWaiting],
  );

  const forceNavigate = useCallback(
    (href: string) => {
      clear();
      setPending(null);
      setSaving(false);
      stopWaiting();
      router.replace(href);
    },
    [clear, router, stopWaiting],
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
    stopWaiting();
    clear();
    setPending(null);
    guard?.discard();
    if (action) void action();
  }

  async function saveAndExit() {
    const action = pending;
    const guard = active.current?.guard;
    if (!guard) return leave();
    setSaving(true);
    const started = visit.current;
    let saved = false;
    try {
      saved = await guard.current.save();
    } catch {
      saved = false;
    }
    setSaving(false);
    if (visit.current !== started) return;
    // A failed save keeps the user on the page with their input; the page shows the failure message.
    if (!saved) return stayAfterFailure(guard);
    setPending(null);
    clear();
    if (action) void action();
  }

  const value = useMemo<BlockerValue>(
    () => ({ isDirty, isWaiting, guardedNavigate, forceNavigate, register }),
    [isDirty, isWaiting, guardedNavigate, forceNavigate, register],
  );

  return (
    <Context value={value}>
      {children}
      <UnsavedChangesDialog
        open={pending !== null}
        saving={saving}
        waiting={waiting}
        onStay={() => {
          stopWaiting();
          setPending(null);
        }}
        onLeave={leave}
        onSaveAndExit={() => void saveAndExit()}
      />
    </Context>
  );
}

/** Navigation helpers. Outside the provider, `guardedNavigate` runs at once and `forceNavigate` replaces the route. */
export function useNavigation(): Pick<BlockerValue, "isDirty" | "isWaiting" | "guardedNavigate" | "forceNavigate"> {
  const context = useContext(Context);
  const router = useRouter();
  return useMemo(
    () =>
      context ?? {
        isDirty: () => false,
        isWaiting: () => false,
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
