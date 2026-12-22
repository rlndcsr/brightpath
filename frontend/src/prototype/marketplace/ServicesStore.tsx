"use client";

import { createContext, useCallback, useContext, useMemo, useState } from "react";
import { SAMPLE_SERVICES, type CoachService, type ServiceDraft, type ServiceStatus } from "./services";

/**
 * PRESENTATION PROTOTYPE. In-memory state for the Coach service screens, provided by the gated
 * `app/(dashboard)/coach/services` layout. Plain React state only: no backend call, no localStorage, sessionStorage or
 * cookies. Refreshing the page or leaving My Services resets it to the sample services.
 */

export type ServiceNotice = { kind: "created" | "updated" | "draft"; id: string; title: string };

type Store = {
  services: CoachService[];
  notice: ServiceNotice | null;
  clearNotice: () => void;
  find: (id: string) => CoachService | undefined;
  /** Saves a new (`id` null) or existing service with the given status; returns its id and sets the notice. */
  save: (id: string | null, draft: ServiceDraft, status: ServiceStatus) => string;
};

const Context = createContext<Store | null>(null);

export function ServicesPrototypeProvider({ children }: { children: React.ReactNode }) {
  const [services, setServices] = useState<CoachService[]>(SAMPLE_SERVICES);
  const [notice, setNotice] = useState<ServiceNotice | null>(null);
  const clearNotice = useCallback(() => setNotice(null), []);

  const store = useMemo<Store>(
    () => ({
      services,
      notice,
      clearNotice,
      find: (id) => services.find((s) => s.id === id),
      save: (id, draft, status) => {
        const clean = { ...draft, title: draft.title.trim() };
        const existing = id ? services.find((s) => s.id === id) : undefined;
        const newId = existing?.id ?? `svc-${Date.now().toString(36)}`;
        const next: CoachService = { ...clean, id: newId, status };
        setServices((list) => (existing ? list.map((s) => (s.id === newId ? next : s)) : [next, ...list]));
        const kind = status === "draft" ? "draft" : existing?.status === "active" ? "updated" : "created";
        setNotice({ kind, id: newId, title: clean.title });
        return newId;
      },
    }),
    [services, notice, clearNotice],
  );

  return <Context.Provider value={store}>{children}</Context.Provider>;
}

export function useServicesPrototype() {
  const store = useContext(Context);
  if (!store) throw new Error("useServicesPrototype must be used inside ServicesPrototypeProvider");
  return store;
}
