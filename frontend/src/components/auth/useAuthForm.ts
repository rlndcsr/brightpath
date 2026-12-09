"use client";

import { useRef, useState, useSyncExternalStore } from "react";
import type { FieldErrors } from "./validation";

export type Notice = { source: "google" | "form"; message: string };

type Values = Record<string, string | boolean>;

const noopSubscribe = () => () => {};

/**
 * Shared state for the Sign Up and Sign In forms (data-model.md, "Form UI state" and "Frontend form
 * changes").
 *
 * - Errors show for a field once the user has edited and left it, or after a submit attempt,
 *   and then update live as the field changes (FR-013). Leaving a field for this form's submit button
 *   defers that field's message until the button is activated or left (see deferUntilSubmitSettles).
 * - A failed submit moves focus to the first invalid field, in field order (FR-015).
 * - A valid submit runs the given async action once; repeat activation is ignored while it is
 *   pending (FR-073).
 * - Server field errors (422) are shown on the matching field until that field is edited.
 * - `ready` is false during server rendering and before hydration, so submit buttons can stay
 *   disabled until the page is interactive (FR-034, FR-039).
 */
export function useAuthForm<V extends Values>(initial: V, validate: (values: V) => FieldErrors<V>) {
  const [values, setValues] = useState<V>(initial);
  const [edited, setEdited] = useState<Partial<Record<keyof V, true>>>({});
  const [touched, setTouched] = useState<Partial<Record<keyof V, true>>>({});
  const [submitted, setSubmitted] = useState(false);
  const [serverErrors, setServerErrorState] = useState<FieldErrors<V>>({});
  const [notice, setNotice] = useState<Notice | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const pending = useRef(false);
  // HTMLElement, so a textarea (profile bio) can take part in focus management as well as inputs.
  const fields = useRef<Partial<Record<keyof V, HTMLElement | null>>>({});
  const ready = useSyncExternalStore(noopSubscribe, () => true, () => false);

  const errors = validate(values);
  const order = Object.keys(initial) as (keyof V)[];

  function errorFor(name: keyof V) {
    if (serverErrors[name]) return serverErrors[name];
    return submitted || touched[name] ? errors[name] : undefined;
  }

  function setValue<K extends keyof V>(name: K, value: V[K]) {
    setValues((prev) => ({ ...prev, [name]: value }));
    setEdited((prev) => (prev[name] ? prev : { ...prev, [name]: true }));
    setServerErrorState((prev) => {
      if (!prev[name]) return prev;
      const next = { ...prev };
      delete next[name];
      return next;
    });
  }

  function markTouched(name: keyof V) {
    setTouched((prev) => (prev[name] ? prev : { ...prev, [name]: true }));
  }

  /**
   * Leaving a field to press this form's own submit button must not show the field's error yet: the message would
   * move the button between press and release, and the click would be lost (quickstart M9). The submit then
   * validates every field. If the button is not activated, the feedback appears as soon as it loses focus or the
   * pointer, so moving to the button never suppresses it. Listeners sit on that button only and remove themselves.
   */
  function deferUntilSubmitSettles(button: HTMLButtonElement, name: keyof V) {
    const events = ["click", "blur", "pointerleave", "pointercancel"] as const;
    const apply = () => {
      for (const type of events) button.removeEventListener(type, apply);
      markTouched(name);
    };
    for (const type of events) button.addEventListener(type, apply);
  }

  /** This form's submit button, if focus is moving to it or it is being pressed (browsers that don't focus on click). */
  function submitBeingActivated(event: React.FocusEvent<HTMLElement>): HTMLButtonElement | null {
    const form = (event.currentTarget as HTMLInputElement | HTMLTextAreaElement).form;
    const next = event.relatedTarget;
    if (next instanceof HTMLButtonElement && next.type === "submit" && next.form === form) return next;
    return form?.querySelector<HTMLButtonElement>('button[type="submit"]:active') ?? null;
  }

  /** Props for a text-like field rendered with AuthField. */
  function field<K extends keyof V>(name: K) {
    return {
      value: values[name] as string,
      error: errorFor(name),
      onChange: (value: string) => setValue(name, value as V[K]),
      onBlur: (event: React.FocusEvent<HTMLElement>) => {
        if (!edited[name]) return;
        const submit = submitBeingActivated(event);
        if (submit) deferUntilSubmitSettles(submit, name);
        else markTouched(name);
      },
      ref: (el: HTMLElement | null) => {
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

  /** Show server-side field errors (already mapped to form field names) and focus the first. */
  function setServerErrors(next: FieldErrors<V>) {
    setServerErrorState(next);
    setNotice(null);
    const first = order.find((name) => next[name]);
    if (first !== undefined) requestAnimationFrame(() => fields.current[first]?.focus());
  }

  async function onSubmit(event: React.FormEvent<HTMLFormElement>, action: (values: V) => Promise<void>) {
    event.preventDefault();
    if (pending.current) return;
    setSubmitted(true);
    const firstInvalid = order.find((name) => errors[name]);
    if (firstInvalid !== undefined) {
      setNotice(null);
      fields.current[firstInvalid]?.focus();
      return;
    }
    pending.current = true;
    setSubmitting(true);
    setNotice(null);
    try {
      await action(values);
    } finally {
      pending.current = false;
      setSubmitting(false);
    }
  }

  return {
    values,
    field,
    checkbox,
    notice,
    ready,
    submitting,
    onSubmit,
    setServerErrors,
    showFormNotice: (message: string) => showNotice({ source: "form", message }),
    showGoogleNotice: (message: string) => showNotice({ source: "google", message }),
  };
}
