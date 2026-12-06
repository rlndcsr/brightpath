"use client";

import { useRef, useState, useSyncExternalStore } from "react";
import type { FieldErrors } from "./validation";

export type Notice = { source: "google" | "form"; message: string };

type Values = Record<string, string | boolean>;

const noopSubscribe = () => () => {};

/**
 * Shared state for the Sign Up and Sign In forms (data-model.md, "Form UI state").
 *
 * - Errors show for a field once the user has edited and left it, or after a submit attempt,
 *   and then update live as the field changes (FR-013).
 * - A failed submit moves focus to the first invalid field, in field order (FR-015).
 * - A valid submit only shows a "not yet available" notice: nothing is sent, stored or
 *   logged (FR-019, FR-021, FR-025).
 * - `ready` is false during server rendering and before hydration, so submit buttons can stay
 *   disabled until the page is interactive (FR-034, FR-039).
 */
export function useAuthForm<V extends Values>(initial: V, validate: (values: V) => FieldErrors<V>) {
  const [values, setValues] = useState<V>(initial);
  const [edited, setEdited] = useState<Partial<Record<keyof V, true>>>({});
  const [touched, setTouched] = useState<Partial<Record<keyof V, true>>>({});
  const [submitted, setSubmitted] = useState(false);
  const [notice, setNotice] = useState<Notice | null>(null);
  const fields = useRef<Partial<Record<keyof V, HTMLInputElement | null>>>({});
  const ready = useSyncExternalStore(noopSubscribe, () => true, () => false);

  const errors = validate(values);
  const order = Object.keys(initial) as (keyof V)[];

  function errorFor(name: keyof V) {
    return submitted || touched[name] ? errors[name] : undefined;
  }

  function setValue<K extends keyof V>(name: K, value: V[K]) {
    setValues((prev) => ({ ...prev, [name]: value }));
    setEdited((prev) => (prev[name] ? prev : { ...prev, [name]: true }));
  }

  /** Props for a text-like field rendered with AuthField. */
  function field<K extends keyof V>(name: K) {
    return {
      value: values[name] as string,
      error: errorFor(name),
      onChange: (value: string) => setValue(name, value as V[K]),
      onBlur: () => {
        if (edited[name]) setTouched((prev) => ({ ...prev, [name]: true }));
      },
      ref: (el: HTMLInputElement | null) => {
        fields.current[name] = el;
      },
    };
  }

  /** Props for a checkbox. Ticking or unticking counts as interacting with it. */
  function checkbox<K extends keyof V>(name: K) {
    return {
      checked: values[name] as boolean,
      error: errorFor(name),
      onChange: (checked: boolean) => {
        setValue(name, checked as V[K]);
        setTouched((prev) => ({ ...prev, [name]: true }));
      },
      ref: (el: HTMLInputElement | null) => {
        fields.current[name] = el;
      },
    };
  }

  // Clearing first and re-setting on the next frame makes screen readers announce a repeated
  // notice again, without ever stacking more than one (spec edge case "Repeated submissions").
  function showNotice(next: Notice) {
    setNotice(null);
    requestAnimationFrame(() => setNotice(next));
  }

  function onSubmit(event: React.FormEvent<HTMLFormElement>, message: string) {
    event.preventDefault();
    setSubmitted(true);
    const firstInvalid = order.find((name) => errors[name]);
    if (firstInvalid !== undefined) {
      setNotice(null);
      fields.current[firstInvalid]?.focus();
      return;
    }
    showNotice({ source: "form", message });
  }

  return {
    field,
    checkbox,
    notice,
    ready,
    onSubmit,
    showGoogleNotice: (message: string) => showNotice({ source: "google", message }),
  };
}
