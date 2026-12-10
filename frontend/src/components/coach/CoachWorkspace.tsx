"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from "react";
import { EMPTY_DRAFT, type Draft } from "./data";

/**
 * Session-only state for the Coach workspace UI (Feature 002, exploratory, pre-specification). Holds the onboarding
 * draft and whether the Coach setup flow was completed, so both survive navigation between the Learner and Coach
 * workspaces within the signed-in layout.
 *
 * Deliberately presentation-layer only: nothing is sent to the backend or written to Web Storage, a full page load
 * resets everything, and "completed" grants no role, permission or Coach capability. The state belongs to the account
 * that created it; if a different account is confirmed, it reads as empty.
 */

type State = { owner: number | null; draft: Draft; completed: boolean };

type CoachWorkspaceValue = {
  draft: Draft;
  completed: boolean;
  update: (patch: Partial<Draft>) => void;
  /** Sets or clears the local photo preview (an object URL that is revoked when replaced). */
  setPhoto: (url: string | null) => void;
  complete: () => void;
};

const Context = createContext<CoachWorkspaceValue | null>(null);

const fresh = (owner: number | null): State => ({ owner, draft: EMPTY_DRAFT, completed: false });

export function CoachWorkspaceProvider({ userId, children }: { userId: number | null; children: React.ReactNode }) {
  const [state, setState] = useState<State>(() => fresh(userId));
  const photoUrl = useRef<string | null>(null);

  // A momentarily missing user (session re-check, back/forward cache) keeps the state; only another account resets it.
  const current = userId === null || state.owner === null || state.owner === userId ? state : fresh(userId);

  const write = useCallback(
    (change: (s: State) => State) =>
      setState((prev) => {
        const base = prev.owner === null || userId === null || prev.owner === userId ? prev : fresh(userId);
        return change({ ...base, owner: userId ?? base.owner });
      }),
    [userId],
  );

  const update = useCallback((patch: Partial<Draft>) => write((s) => ({ ...s, draft: { ...s.draft, ...patch } })), [write]);

  const setPhoto = useCallback(
    (url: string | null) => {
      if (photoUrl.current) URL.revokeObjectURL(photoUrl.current);
      photoUrl.current = url;
      update({ photoUrl: url });
    },
    [update],
  );

  const complete = useCallback(() => write((s) => ({ ...s, completed: true })), [write]);

  useEffect(
    () => () => {
      if (photoUrl.current) URL.revokeObjectURL(photoUrl.current);
    },
    [],
  );

  const value = useMemo<CoachWorkspaceValue>(
    () => ({ draft: current.draft, completed: current.completed, update, setPhoto, complete }),
    [current.draft, current.completed, update, setPhoto, complete],
  );

  return <Context value={value}>{children}</Context>;
}

export function useCoachWorkspace(): CoachWorkspaceValue {
  const value = useContext(Context);
  if (!value) throw new Error("useCoachWorkspace must be used inside <CoachWorkspaceProvider>.");
  return value;
}

/** Share of the Coach profile filled in, for the dashboard's setup progress (illustrative weighting). */
export function profileProgress(d: Draft): { percent: number; missing: string[] } {
  const checks: [boolean, string][] = [
    [!!d.photoUrl, "Add a profile photo"],
    [!!d.headline.trim(), "Add a headline"],
    [!!d.bio.trim(), "Write your introduction"],
    [d.languages.length > 0, "Choose your languages"],
    [d.categories.length > 0, "Choose your learning areas"],
    [d.skills.length > 0, "Add subjects and skills"],
    [!!d.experience.trim(), "Describe your experience"],
    [!!(d.education.trim() || d.certifications.trim()), "Add education or certifications"],
  ];
  const done = checks.filter(([ok]) => ok).length;
  return { percent: Math.round((done / checks.length) * 100), missing: checks.filter(([ok]) => !ok).map(([, label]) => label) };
}
