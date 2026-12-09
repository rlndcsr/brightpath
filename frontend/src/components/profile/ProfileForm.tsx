"use client";

import { useEffect, useId, useRef } from "react";
import { AuthField, FieldError, NoticeRegion } from "@/components/auth/AuthField";
import { useAuth } from "@/components/auth/AuthProvider";
import { mapFieldErrors, SESSION_EXPIRED_MESSAGE, tooManyAttemptsMessage } from "@/components/auth/outcomes";
import { useAuthForm } from "@/components/auth/useAuthForm";
import { codePoints } from "@/components/auth/validation";
import { ApiError, NetworkError, profileApi, type Profile, type ProfileFields } from "@/lib/api";
import { BIO_MAX, FIELD_MAP, LIMITS, toFormValues, toUpdate, validateProfile, type ProfileFormValues } from "./validation";

type Props = {
  profile: ProfileFields;
  onSaved: (data: Profile) => void;
  onCancel: () => void;
};

/**
 * Edit mode of My Profile (US10; contracts/ui-routes.md "Increment 3"). Values survive every recoverable failure;
 * a save is never retried automatically (apart from the API client's single CSRF refresh on 419).
 */
export function ProfileForm({ profile, onSaved, onCancel }: Props) {
  const form = useAuthForm<ProfileFormValues>(toFormValues(profile), validateProfile);
  const auth = useAuth();
  const firstField = useRef<HTMLElement | null>(null);

  useEffect(() => {
    firstField.current?.focus();
  }, []);

  async function save(values: ProfileFormValues) {
    try {
      const { data } = await profileApi.update(toUpdate(values));
      onSaved(data);
    } catch (error) {
      if (error instanceof NetworkError) {
        form.showFormNotice(
          "We couldn't confirm whether your changes were saved. Your entries are still here; check your connection and save again.",
        );
        return;
      }
      if (!(error instanceof ApiError)) throw error;

      if (error.status === 422) {
        const fieldErrors = mapFieldErrors(error.body.errors, FIELD_MAP);
        if (Object.keys(fieldErrors).length > 0) form.setServerErrors(fieldErrors);
        else form.showFormNotice("Some details couldn't be saved. Please check them and try again.");
      } else if (error.status === 401 || error.status === 403) {
        // The session ended or the account was restricted: re-check, and the guard takes the user to Sign In.
        const status = await auth.refresh();
        if (status === "authenticated") form.showFormNotice("Your changes weren't saved. Please try again.");
      } else if (error.status === 419) form.showFormNotice(SESSION_EXPIRED_MESSAGE);
      else if (error.status === 429) form.showFormNotice(tooManyAttemptsMessage(error));
      else form.showFormNotice("Something went wrong, and your changes weren't saved. Please try again.");
    }
  }

  const first = form.field("firstName");

  return (
    <form
      noValidate
      method="post"
      aria-label="Edit personal information"
      aria-busy={form.submitting || undefined}
      onSubmit={(e) => form.onSubmit(e, save)}
      className="mt-5"
    >
      {/* Pairs read across, then down: First/Last, Middle/Suffix, Display/Mobile; the bio spans both columns.
          DOM order is the visual order, so Tab follows the same path. Hints and errors wrap within their column. */}
      <div className="grid items-start gap-x-6 gap-y-5 sm:grid-cols-2">
        <AuthField
          label="First name"
          type="text"
          autoComplete="given-name"
          maxLength={LIMITS.firstName}
          {...first}
          ref={(el: HTMLInputElement | null) => {
            first.ref(el);
            firstField.current = el;
          }}
        />
        <AuthField label="Last name" type="text" autoComplete="family-name" maxLength={LIMITS.lastName} {...form.field("lastName")} />
        <AuthField label="Middle name (optional)" type="text" autoComplete="additional-name" maxLength={LIMITS.middleName} {...form.field("middleName")} />
        <AuthField
          label="Suffix (optional)"
          type="text"
          autoComplete="honorific-suffix"
          maxLength={LIMITS.suffix}
          placeholder="e.g. Jr., III"
          {...form.field("suffix")}
        />
        <AuthField
          label="Display name (optional)"
          type="text"
          autoComplete="nickname"
          maxLength={LIMITS.displayName}
          hint="The name you'd like to be called. It doesn't replace your account name."
          {...form.field("displayName")}
        />
        <AuthField
          label="Mobile number (optional)"
          type="tel"
          autoComplete="tel"
          maxLength={20}
          placeholder="0917 123 4567"
          hint="Philippine mobile number. Private to you and not verified."
          {...form.field("mobileNumber")}
        />
        <div className="sm:col-span-2">
          <BioField {...form.field("bio")} />
        </div>
      </div>

      <div className="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
        <button type="button" onClick={onCancel} disabled={form.submitting} className="btn btn-secondary disabled:opacity-55">
          Cancel
        </button>
        <button
          type="submit"
          disabled={!form.ready}
          aria-disabled={form.submitting || undefined}
          className="btn btn-primary disabled:cursor-not-allowed disabled:opacity-55 aria-disabled:cursor-progress aria-disabled:opacity-80"
        >
          {form.submitting ? "Saving…" : "Save changes"}
        </button>
      </div>
      <NoticeRegion notice={form.notice} source="form" />
    </form>
  );
}

type BioFieldProps = {
  value: string;
  error?: string;
  onChange: (value: string) => void;
  onBlur: (event: React.FocusEvent<HTMLElement>) => void;
  ref: (el: HTMLElement | null) => void;
};

/** Multi-line bio with a character count in code points, matching the backend's limit. */
function BioField({ value, error, onChange, onBlur, ref }: BioFieldProps) {
  const id = useId();
  const count = codePoints(value.replace(/\r\n?/g, "\n").trim());
  const describedBy = [`${id}-hint`, error ? `${id}-error` : null].filter(Boolean).join(" ");

  return (
    <div>
      <label htmlFor={id} className="block text-[14px] font-semibold text-navy">
        Short bio (optional)
      </label>
      <textarea
        ref={ref}
        id={id}
        value={value}
        rows={4}
        onChange={(e) => onChange(e.target.value)}
        onBlur={onBlur}
        aria-invalid={error ? true : undefined}
        aria-describedby={describedBy}
        className={`mt-2 block w-full resize-y rounded-[20px]! border bg-white px-5 py-3 text-[15px] leading-[1.5] text-navy caret-navy outline-transparent! transition-[border-color,box-shadow] duration-150 ${
          error
            ? "border-error focus:shadow-[inset_0_0_0_1px_var(--color-error)]"
            : "border-navy/55 hover:border-navy/80 focus:border-navy focus:shadow-[inset_0_0_0_1px_var(--color-navy)]"
        }`}
      />
      <p id={`${id}-hint`} className="mt-2 flex justify-between gap-3 text-[13px] leading-snug text-ink">
        <span>A few words about you and what you&apos;d like to learn.</span>
        <span className={count > BIO_MAX ? "font-semibold text-error" : undefined}>
          {count}/{BIO_MAX}
        </span>
      </p>
      <FieldError id={`${id}-error`} message={error} />
    </div>
  );
}
