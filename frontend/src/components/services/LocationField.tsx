"use client";

import { FieldError } from "@/components/auth/AuthField";
import type { ServiceLocation } from "@/lib/api";
import { LOCATION_NONE, OUTDATED_LOCATION } from "@/lib/services/form";
import type { LocationsState } from "./useServiceData";

type Props = {
  id: string;
  value: ServiceLocation | null;
  onChange: (value: ServiceLocation | null) => void;
  state: LocationsState;
  onRetry: () => void;
  error?: string;
};

/**
 * The province or equivalent area, then its city or municipality, from the supported places only. It never asks for a
 * street address or meeting place (FR-012). A saved place that is no longer supported stays visible, marked, until the
 * Coach chooses another one (FR-067).
 */
export function LocationField({ id, value, onChange, state, onRetry, error }: Props) {
  const areas = state.areas ?? [];
  const area = areas.find((a) => a.id === value?.area.id);
  const cities = area?.cities ?? [];
  const loaded = state.phase === "ready";
  const areaOutdated = loaded && value !== null && !area;
  const cityOutdated = loaded && !!area && !!value?.city && !cities.some((c) => c.id === value.city?.id);
  const outdated = areaOutdated || cityOutdated;
  const none = loaded && areas.length === 0;
  const describedBy = `${id}-hint${error ? ` ${id}-error` : ""}`;

  return (
    <fieldset aria-describedby={describedBy}>
      <legend className="text-[14px] font-semibold text-navy">Location</legend>
      <div className="mt-3 grid gap-4 sm:grid-cols-2">
        <div>
          <label htmlFor={id} className="block text-[13.5px] font-medium text-navy">
            Province or area
          </label>
          <select
            id={id}
            value={value?.area.id ?? ""}
            disabled={!loaded || (none && !value)}
            aria-invalid={error ? true : undefined}
            aria-describedby={describedBy}
            onChange={(e) => {
              const next = areas.find((a) => a.id === e.target.value);
              onChange(next ? { area: { id: next.id, name: next.name }, city: null } : null);
            }}
            className="field mt-1.5 h-11 px-3"
          >
            <option value="">{state.phase === "loading" ? "Loading…" : "Choose a province or area"}</option>
            {value && !area && (
              <option value={value.area.id}>
                {value.area.name}
                {loaded ? " (no longer supported)" : ""}
              </option>
            )}
            {areas.map((a) => (
              <option key={a.id} value={a.id}>
                {a.name}
              </option>
            ))}
          </select>
        </div>
        <div>
          <label htmlFor={`${id}-city`} className="block text-[13.5px] font-medium text-navy">
            City or municipality
          </label>
          <select
            id={`${id}-city`}
            value={value?.city?.id ?? ""}
            disabled={!loaded || !area}
            aria-invalid={error ? true : undefined}
            aria-describedby={describedBy}
            onChange={(e) => {
              if (!area) return;
              const next = cities.find((c) => c.id === e.target.value);
              onChange({ area: { id: area.id, name: area.name }, city: next ? { id: next.id, name: next.name } : null });
            }}
            className="field mt-1.5 h-11 px-3"
          >
            <option value="">{area ? "Choose a city or municipality" : "Choose an area first"}</option>
            {value?.city && (cityOutdated || !area) && (
              <option value={value.city.id}>
                {value.city.name}
                {loaded ? " (no longer supported)" : ""}
              </option>
            )}
            {cities.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        </div>
      </div>
      <p id={`${id}-hint`} className={`mt-2 text-[13px] leading-snug ${(outdated || none) && !error ? "font-medium text-warning" : "text-ink"}`}>
        {none
          ? `${LOCATION_NONE} You can save a draft without a location.`
          : outdated && !error
            ? OUTDATED_LOCATION
            : "Cities outside any province are listed under their region. Only the area and city are saved. Don't enter an address or meeting place anywhere in your service."}
      </p>
      {state.phase === "error" && (
        <p role="alert" className="mt-2 text-[13.5px] text-navy">
          We couldn&apos;t load the locations.{" "}
          <button id={`${id}-retry`} type="button" onClick={onRetry} className="font-semibold underline underline-offset-2">
            Try again
          </button>
        </p>
      )}
      <FieldError id={`${id}-error`} message={error} />
    </fieldset>
  );
}
