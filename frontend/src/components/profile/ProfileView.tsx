"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { Icon } from "@/components/dashboard/icons";
import { ApiError, profileApi, type Profile } from "@/lib/api";
import { initials } from "@/lib/initials";
import { ProfileForm } from "./ProfileForm";
import { formatMobile } from "./validation";

const card =
  "rounded-[28px] bg-white p-6 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)] ring-1 ring-navy/8 sm:p-8";

/**
 * My Profile (US9, US10; contracts/ui-routes.md "Increment 3"). Shows only what the backend returned for the
 * session user. Profile data lives in component memory only, never in Web Storage (FR-092).
 */
export function ProfileView() {
  const auth = useAuth();
  const { refresh } = auth;
  const [phase, setPhase] = useState<"loading" | "ready" | "error">("loading");
  const [data, setData] = useState<Profile | null>(null);
  const [mode, setMode] = useState<"view" | "edit">("view");
  const [savedMessage, setSavedMessage] = useState("");
  const editButton = useRef<HTMLButtonElement | null>(null);
  const focusEdit = useRef(false);
  // Every load and every save takes a new number; a response that is no longer the latest is ignored, so an
  // older GET can never overwrite a newer save (FR-091).
  const sequence = useRef(0);

  const load = useCallback(() => {
    const id = ++sequence.current;
    profileApi.get().then(
      ({ data: next }) => {
        if (id !== sequence.current) return;
        setData(next);
        setPhase("ready");
      },
      (error: unknown) => {
        if (id !== sequence.current) return;
        // Session ended or account restricted: the shared state changes and the guard goes to Sign In.
        if (error instanceof ApiError && (error.status === 401 || error.status === 403)) void refresh();
        else setPhase("error");
      },
    );
  }, [refresh]);

  useEffect(() => {
    load();
  }, [load]);

  useEffect(() => {
    if (mode === "view" && focusEdit.current) {
      focusEdit.current = false;
      editButton.current?.focus();
    }
  }, [mode]);

  function retry() {
    setPhase("loading");
    load();
  }

  function startEditing() {
    setSavedMessage("");
    setMode("edit");
  }

  function finishEditing() {
    focusEdit.current = true;
    setMode("view");
  }

  function onSaved(next: Profile) {
    sequence.current += 1;
    setData(next);
    auth.applyProfile({ first_name: next.profile.first_name, last_name: next.profile.last_name });
    setSavedMessage("Your profile was saved.");
    finishEditing();
  }

  if (phase === "error") {
    return (
      <div className="mx-auto w-full max-w-[560px] px-5 py-16 text-center">
        <div className={card}>
          <h1 className="font-serif text-[24px] font-medium tracking-[-0.015em] text-navy">My Profile</h1>
          <p role="alert" className="mt-3 text-[16px] leading-[1.55] text-navy">
            We couldn&apos;t load your profile. Check your connection and try again.
          </p>
          <button type="button" onClick={retry} className="btn btn-primary mt-6">
            Try again
          </button>
        </div>
      </div>
    );
  }

  if (phase === "loading" || !data) return <ProfileSkeleton />;

  const { profile, account } = data;
  const fullName = [profile.first_name, profile.middle_name, profile.last_name, profile.suffix].filter(Boolean).join(" ");

  return (
    // Side padding and max width come from the workspace shell.
    <div className="rise w-full pb-16 pt-6 sm:pt-8">
      {/* Identity summary: who this is, that it's private, the bio, and the single Edit profile action. */}
      <section aria-labelledby="profile-heading" className={`${card} flex flex-col gap-5 sm:flex-row sm:items-center sm:gap-6`}>
        <span
          aria-hidden="true"
          className="inline-flex size-20 shrink-0 items-center justify-center rounded-full bg-navy font-serif text-[30px] font-semibold text-white ring-4 ring-sky-pale sm:size-24 sm:text-[34px]"
        >
          {initials(profile.first_name, profile.last_name)}
        </span>
        <div className="min-w-0 flex-1">
          <h1 id="profile-heading" className="text-[14px] font-semibold text-ink">
            My Profile
          </h1>
          <p className="mt-1 font-serif text-[28px] font-medium leading-[1.12] tracking-[-0.02em] text-navy wrap-anywhere sm:text-[34px]">{fullName}</p>
          <p className="mt-2 flex items-center gap-1.5 text-[14px] leading-snug text-ink">
            <Icon name="lock" size={16} className="shrink-0" />
            Private to you. Others can&apos;t see these details.
          </p>
          {profile.bio ? (
            <p className="mt-3 max-w-[68ch] whitespace-pre-line text-[15px] leading-[1.55] text-navy wrap-anywhere">{profile.bio}</p>
          ) : (
            <p className="mt-3 text-[15px] leading-[1.55] text-ink">No short bio yet. Add one with Edit profile.</p>
          )}
        </div>
        {mode === "view" && (
          <button ref={editButton} type="button" onClick={startEditing} className="btn btn-secondary self-start sm:self-center">
            Edit profile
          </button>
        )}
      </section>

      <div role="status" className={savedMessage ? "mt-6" : undefined}>
        {savedMessage && (
          <p className="flex items-start gap-2.5 rounded-2xl bg-mint/15 px-4 py-3 text-[14px] font-medium leading-snug text-navy ring-1 ring-mint/50">
            <svg className="mt-0.5 shrink-0" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
              <path d="M5 12.5l4.5 4.5L19 7.5" />
            </svg>
            {savedMessage}
          </p>
        )}
      </div>

      {/* Two columns (≈62:38) from lg; stacked below. Cards keep their own height. */}
      <div className="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)] lg:items-start">
        <section aria-labelledby="personal-heading" className={card}>
          <h2 id="personal-heading" className="font-serif text-[24px] font-medium tracking-[-0.015em] text-navy">
            Personal information
          </h2>

          {mode === "edit" ? (
            <ProfileForm profile={profile} onSaved={onSaved} onCancel={finishEditing} />
          ) : (
            // Same pairs as the edit form. The bio is shown in the summary card above, not repeated here.
            <dl className="-mb-4 mt-5 grid gap-x-6 sm:grid-cols-2">
              <Row term="First name" value={profile.first_name} />
              <Row term="Last name" value={profile.last_name} />
              <Row term="Middle name" value={profile.middle_name} />
              <Row term="Suffix" value={profile.suffix} />
              <Row term="Display name" value={profile.display_name} />
              <Row term="Mobile number" value={profile.mobile_number && formatMobile(profile.mobile_number)} note={profile.mobile_number ? "Not verified" : undefined} />
            </dl>
          )}
        </section>

        <section aria-labelledby="account-info-heading" className={card}>
          <h2 id="account-info-heading" className="font-serif text-[24px] font-medium tracking-[-0.015em] text-navy">
            Account information
          </h2>
          <p className="mt-1.5 text-[14px] leading-snug text-ink">Managed by BrightPath. These details can&apos;t be edited here.</p>
          <dl className="-mb-4 mt-5 grid">
            <Row term="Email" value={account.email} breakAll />
            <Row term="Email verification" value={account.email_verified_at ? "Verified" : "Not verified"} />
            <Row term="Account status" value={account.status === "active" ? "Active" : account.status} />
            <Row term="Member since" value={account.created_at ? formatDate(account.created_at) : null} />
          </dl>
        </section>
      </div>
    </div>
  );
}

function Row({
  term,
  value,
  note,
  breakAll,
}: {
  term: string;
  value: string | null | undefined;
  note?: string;
  breakAll?: boolean;
}) {
  // Label above value, each item ruled on top: works the same in one column, two columns, and the narrow side card.
  return (
    <div className="grid min-w-0 content-start gap-1 border-t border-navy/8 py-4">
      <dt className="text-[14px] font-semibold text-ink">{term}</dt>
      <dd className="text-[16px] font-medium text-navy">
        {value ? (
          <span className={breakAll ? "break-all" : "wrap-anywhere"}>{value}</span>
        ) : (
          <span className="font-normal text-ink">Not provided</span>
        )}
        {note && <span className="mt-1 block text-[14px] font-normal leading-snug text-ink">{note}</span>}
      </dd>
    </div>
  );
}

function formatDate(iso: string): string {
  return new Intl.DateTimeFormat("en-PH", { dateStyle: "long", timeZone: "Asia/Manila" }).format(new Date(iso));
}

function ProfileSkeleton() {
  return (
    <div aria-busy="true" aria-live="polite" className="w-full pb-16 pt-6 sm:pt-8">
      <span className="sr-only">Loading your profile…</span>
      <div aria-hidden="true" className="animate-pulse motion-reduce:animate-none">
        <div className="flex items-center gap-5 rounded-[28px] bg-white p-6 ring-1 ring-navy/8 sm:p-8">
          <div className="size-20 shrink-0 rounded-full bg-navy/8 sm:size-24" />
          <div className="grid flex-1 gap-3">
            <div className="h-8 w-1/2 max-w-[320px] rounded-full bg-navy/8" />
            <div className="h-4 w-2/3 max-w-[420px] rounded-full bg-navy/6" />
          </div>
        </div>
        <div className="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)] lg:items-start">
          {[{ rows: 6, cols: "sm:grid-cols-2" }, { rows: 4, cols: "" }].map(({ rows, cols }, card) => (
            <div key={card} className="rounded-[28px] bg-white p-6 ring-1 ring-navy/8 sm:p-8">
              <div className="h-6 w-1/2 rounded-full bg-navy/8" />
              <div className={`mt-6 grid gap-5 gap-x-6 ${cols}`}>
                {Array.from({ length: rows }, (_, row) => (
                  <div key={row} className="h-5 w-full rounded-full bg-navy/6" />
                ))}
              </div>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}
