"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { useCoachStatus } from "@/components/coach/CoachStatusProvider";
import { ApiError, coachApi, servicesApi, SERVICE_NOT_FOUND, type CoachProfile, type CoachService, type LocationArea } from "@/lib/api";

/**
 * After a 401 or 403: checks the session first, then the Coach state (Feature 002 contracts §0.4). False when the
 * Feature 001 handling takes over.
 */
export function useAccessCheck(): () => Promise<boolean> {
  const { refresh: refreshAuth } = useAuth();
  const { refresh: refreshCoach } = useCoachStatus();
  return useCallback(async () => {
    if ((await refreshAuth()) !== "authenticated") return false;
    await refreshCoach();
    return true;
  }, [refreshAuth, refreshCoach]);
}

export type ServiceData =
  | { phase: "loading" | "error" | "missing"; service: null; profile: null }
  | { phase: "ready"; service: CoachService | null; profile: CoachProfile };

const pending = (phase: "loading" | "error" | "missing"): ServiceData => ({ phase, service: null, profile: null });

/**
 * The saved service (none for a new one) with the Coach profile it is presented with. A new `version` reads it again
 * while the page stays on screen; the editor passes none, because reading again must not touch unsaved input.
 */
export function useServiceData(serviceId: string | null, version = "") {
  const [data, setData] = useState<ServiceData>(pending("loading"));
  const [attempt, setAttempt] = useState(0);
  const checkAccess = useAccessCheck();
  const access = useRef(checkAccess);
  useEffect(() => {
    access.current = checkAccess;
  });

  useEffect(() => {
    let active = true;
    Promise.all([serviceId === null ? null : servicesApi.get(serviceId), coachApi.getProfile()]).then(
      ([service, profile]) => {
        if (active) setData({ phase: "ready", service: service?.data ?? null, profile: profile.data });
      },
      (error: unknown) => {
        if (!active) return;
        const status = error instanceof ApiError ? error.status : 0;
        if (status === 404 && error instanceof ApiError && error.body.message === SERVICE_NOT_FOUND) return setData(pending("missing"));
        if (status === 401 || status === 403 || status === 404) void access.current();
        setData(pending("error"));
      },
    );
    return () => {
      active = false;
    };
  }, [serviceId, attempt, version]);

  const retry = useCallback(() => {
    setData(pending("loading"));
    setAttempt((n) => n + 1);
  }, []);
  const setService = useCallback((service: CoachService) => setData((d) => (d.phase === "ready" ? { ...d, service } : d)), []);
  /** Reads again while the current page stays on screen. */
  const reload = useCallback(() => setAttempt((n) => n + 1), []);
  return { data, retry, reload, setService };
}

export type LocationsState = { phase: "idle" | "loading" | "error"; areas: null } | { phase: "ready"; areas: LocationArea[] };

/** Supported places, read once a face-to-face format needs them. */
export function useServiceLocations(needed: boolean): { state: LocationsState; retry: () => void } {
  const [result, setResult] = useState<{ areas: LocationArea[] | null; failed: boolean }>({ areas: null, failed: false });
  const wanted = needed && result.areas === null && !result.failed;
  useEffect(() => {
    if (!wanted) return;
    let active = true;
    servicesApi.locations().then(
      ({ data }) => active && setResult({ areas: data.areas, failed: false }),
      () => active && setResult({ areas: null, failed: true }),
    );
    return () => {
      active = false;
    };
  }, [wanted]);
  const retry = useCallback(() => setResult({ areas: null, failed: false }), []);
  const state: LocationsState = result.areas
    ? { phase: "ready", areas: result.areas }
    : { phase: result.failed ? "error" : wanted ? "loading" : "idle", areas: null };
  return { state, retry };
}
