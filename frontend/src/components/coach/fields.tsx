"use client";

import { useState } from "react";
import { FieldError } from "@/components/auth/AuthField";
import { Icon } from "@/components/dashboard/icons";
import { countCodePoints, normalizeSkill } from "@/lib/coach/text";

// Form primitives for Coach onboarding. They mirror the visual language of AuthField and the My Profile bio field
// (the shared `.field` input class: navy borders, 2px focus border) so the flow reads as part of BrightPath. Inputs carry no `name`
// attribute: values are sent as JSON by the page, never by a native form submission. Counters count code points
// after NFC normalization and trimming, as the backend does (research R11).

type TextProps = {
  id: string;
  label: string;
  value: string;
  onChange: (value: string) => void;
  hint?: React.ReactNode;
  error?: string;
  placeholder?: string;
  maxLength?: number;
  /** Shows a live character count against this limit. */
  count?: number;
  multiline?: boolean;
  rows?: number;
  type?: "text" | "url";
};

export function TextField({ id, label, value, onChange, hint, error, placeholder, maxLength, count, multiline, rows = 4, type = "text" }: TextProps) {
  const describedBy = [hint || count ? `${id}-hint` : null, error ? `${id}-error` : null].filter(Boolean).join(" ") || undefined;
  const shared = {
    id,
    value,
    placeholder,
    maxLength,
    "aria-invalid": error ? true : undefined,
    "aria-describedby": describedBy,
  } as const;
  const length = countCodePoints(value, multiline);

  return (
    <div>
      <label htmlFor={id} className="block text-[14px] font-semibold text-navy">
        {label}
      </label>
      {multiline ? (
        <textarea
          {...shared}
          rows={rows}
          onChange={(e) => onChange(e.target.value)}
          className="field mt-2 block resize-y px-3.5 py-2.5 leading-[1.5]"
        />
      ) : (
        <input
          {...shared}
          type={type}
          onChange={(e) => onChange(e.target.value)}
          spellCheck={type === "url" ? false : undefined}
          className="field mt-2 h-11 px-3.5"
        />
      )}
      {(hint || count) && (
        <p id={`${id}-hint`} className="mt-2 flex justify-between gap-3 text-[13px] leading-snug text-ink">
          <span>{hint}</span>
          {count && (
            <span className={`shrink-0 tabular-nums ${length > count ? "font-semibold text-error" : ""}`}>
              {length}/{count}
            </span>
          )}
        </p>
      )}
      <FieldError id={`${id}-error`} message={error} />
    </div>
  );
}

/** A toggle chip: a button with aria-pressed, used for multi-select choices. */
export function Chip({ selected, onToggle, children }: { selected: boolean; onToggle: () => void; children: React.ReactNode }) {
  return (
    <button
      type="button"
      aria-pressed={selected}
      onClick={onToggle}
      className={`inline-flex min-h-10 items-center gap-1.5 rounded-full px-4 text-[14px] font-medium transition-colors duration-150 ${
        selected ? "bg-navy text-white ring-1 ring-navy" : "bg-white text-navy ring-1 ring-navy/20 hover:bg-sky-pale hover:ring-navy/40"
      }`}
    >
      {selected && <Icon name="check" size={16} />}
      {children}
    </button>
  );
}

/** A group of choices with a visible legend, optional hint and error. */
export function ChoiceGroup({
  id,
  legend,
  hint,
  error,
  children,
}: {
  id: string;
  legend: string;
  hint?: string;
  error?: string;
  children: React.ReactNode;
}) {
  return (
    <fieldset
      id={id}
      tabIndex={-1}
      aria-describedby={[hint ? `${id}-hint` : null, error ? `${id}-error` : null].filter(Boolean).join(" ") || undefined}
      className="rounded-xl outline-offset-4"
    >
      <legend className="text-[14px] font-semibold text-navy">{legend}</legend>
      {hint && (
        <p id={`${id}-hint`} className="mt-1 text-[13px] leading-snug text-ink">
          {hint}
        </p>
      )}
      <div className="mt-3 flex flex-wrap gap-2">{children}</div>
      <FieldError id={`${id}-error`} message={error} />
    </fieldset>
  );
}

/**
 * Free-text tag entry: type a skill and press Enter or Add. `onAdd` returns an error message when the skill can't be
 * added (length, duplicate or limit, FR-018); the typed text is then kept and the error is shown with the field.
 */
export function TagInput({
  id,
  label,
  hint,
  onAdd,
  disabled,
  maxLength,
  error: submitted,
  text,
  onText,
}: {
  id: string;
  label: string;
  hint?: string;
  onAdd: (value: string) => string | null;
  disabled?: boolean;
  maxLength: number;
  /** An error about the whole list from a submission. One about the typed text comes first. */
  error?: string;
  /** Pass both when the form needs to know about text that was typed but not added yet. */
  text?: string;
  onText?: (text: string) => void;
}) {
  const [own, setOwn] = useState("");
  const value = text ?? own;
  const setValue = onText ?? setOwn;
  const [typed, setTyped] = useState<string | null>(null);
  const error = typed ?? submitted ?? null;
  const add = () => {
    const v = normalizeSkill(value);
    if (!v) return;
    const problem = onAdd(v);
    setTyped(problem);
    if (!problem) setValue("");
  };
  const describedBy = [hint ? `${id}-hint` : null, error ? `${id}-error` : null].filter(Boolean).join(" ") || undefined;

  return (
    <div>
      <label htmlFor={id} className="block text-[14px] font-semibold text-navy">
        {label}
      </label>
      <div className="mt-2 flex gap-2">
        <input
          id={id}
          type="text"
          value={value}
          maxLength={maxLength}
          disabled={disabled}
          aria-invalid={error ? true : undefined}
          aria-describedby={describedBy}
          placeholder={disabled ? "Skill limit reached" : "e.g. Algebra, Calligraphy, Excel"}
          onChange={(e) => {
            setValue(e.target.value);
            setTyped(null);
          }}
          onKeyDown={(e) => {
            if (e.key === "Enter") {
              e.preventDefault();
              add();
            }
          }}
          className="field h-11 min-w-0 flex-1 px-3.5"
        />
        <button type="button" onClick={add} disabled={disabled} className="btn btn-secondary shrink-0">
          <Icon name="plus" size={18} />
          Add
        </button>
      </div>
      {hint && (
        <p id={`${id}-hint`} className="mt-2 text-[13px] leading-snug text-ink">
          {hint}
        </p>
      )}
      <FieldError id={`${id}-error`} message={error ?? undefined} />
    </div>
  );
}
