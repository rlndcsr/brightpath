"use client";

import { useEffect, useRef, useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { Icon } from "@/components/dashboard/icons";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import { ApiError, coachApi, type CoachProfile, type CoachStatus } from "@/lib/api";
import { languageLabel, learningAreaLabel } from "@/lib/coach/catalog";
import { checkLink } from "@/lib/coach/text";
import { initials } from "@/lib/initials";
import { CoachProfileEditor } from "./CoachProfileEditor";
import { CoachGate } from "./CoachGate";
import { useCoachStatus } from "./CoachStatusProvider";
import { useObjectUrls, useSavedPhotoUrl } from "./PhotoField";
import { StatusPanel } from "./StatusPanel";

/**
 * Professional profile (`/coach/profile`; contracts/ui-routes.md §6; US4, US5, US7 to US9; FR-044 to FR-052, FR-087).
 *
 * - View of every saved field, the photo (owner-only object URL) or initials, and the lifecycle status panel. The
 *   `#lifecycle` anchor is where the Paused banner leads; Increment 4 adds the lifecycle actions in that section.
 * - The Edit button exists only when the backend says so (`capabilities.edit_profile` and a non-read-only profile).
 *   The read-only modes (deactivated, suspended, ineligible) show no Edit button and no restriction details.
 * - Edit permission revoked (ui-routes §6.1): a 403 on Save or a refreshed state without `edit_profile` closes the
 *   editor without its confirmation and drops the input.
 */

const card = "rounded-[28px] bg-white ring-1 ring-navy/8 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)]";

const REVOKED_NOTICE = "Your changes couldn't be saved.";

/** `/coach/profile`: the gate admits every state with a Coach profile. Keyed by account, so nothing carries across accounts. */
export function CoachProfilePageView() {
  const { user } = useAuth();
  return <CoachGate page="profile">{(coach) => <CoachProfileScreen key={user?.id ?? "signed-out"} coach={coach} />}</CoachGate>;
}

type Phase = "loading" | "ready" | "empty" | "error";

function CoachProfileScreen({ coach }: { coach: CoachStatus }) {
  const auth = useAuth();
  const coachStatus = useCoachStatus();
  const urls = useObjectUrls();
  const [phase, setPhase] = useState<Phase>("loading");
  const [profile, setProfile] = useState<CoachProfile | null>(null);
  const [editing, setEditing] = useState(false);
  const [notice, setNotice] = useState("");
  const sequence = useRef(0);
  const headingRef = useRef<HTMLHeadingElement>(null);
  const editRef = useRef<HTMLButtonElement>(null);

  const savedUrl = useSavedPhotoUrl(profile?.profile.photo?.id ?? null, urls);
  const canEdit = coach.capabilities.edit_profile && !!profile && !profile.read_only && profile.revision !== undefined;

  async function load() {
    const id = ++sequence.current;
    try {
      const { data } = await coachApi.getProfile();
      if (id !== sequence.current) return;
      setProfile(data);
      setPhase("ready");
    } catch (error) {
      if (id !== sequence.current) return;
      if (error instanceof ApiError && error.status === 404) {
        void coachStatus.refresh();
        setProfile(null);
        return setPhase("empty");
      }
      if (error instanceof ApiError && (error.status === 401 || error.status === 403)) {
        // Contracts §0.4: re-check the session, then the Coach state.
        const status = await auth.refresh();
        if (id !== sequence.current) return;
        if (status === "authenticated") void coachStatus.refresh();
      }
      // A failed reload keeps the confirmed profile on screen; a failed first load shows the error card.
      setPhase((current) => (current === "ready" ? current : "error"));
    }
  }
  const loadRef = useRef(load);
  useEffect(() => {
    loadRef.current = load;
  });

  // Loads on arrival and again when the backend-confirmed state or edit permission changes.
  const { state } = coach;
  const mayEdit = coach.capabilities.edit_profile;
  useEffect(() => {
    void loadRef.current();
  }, [state, mayEdit]);

  // The Paused banner leads here with #lifecycle; the section exists only after the profile has loaded.
  useEffect(() => {
    if (phase === "ready" && window.location.hash === "#lifecycle") document.getElementById("lifecycle")?.scrollIntoView();
  }, [phase]);

  // Edit permission revoked by a refreshed state: the editor (and its confirmation) are removed without a prompt, so
  // the input is discarded with it and never shown again (ui-routes §6.1). Adjusted during render, not in an effect.
  if (editing && !canEdit) {
    setEditing(false);
    setNotice(REVOKED_NOTICE);
  }
  useEffect(() => {
    if (notice === REVOKED_NOTICE) headingRef.current?.focus();
  }, [notice]);

  // Focus returns to Edit profile once the editor has actually been removed. Moving it from a frame callback raced
  // the commit after an awaited Save: the modal could still be open, the page inert, and the focus call ignored.
  const focusEditOnClose = useRef(false);
  function returnFocus() {
    focusEditOnClose.current = true;
  }
  useEffect(() => {
    if (editing || !focusEditOnClose.current) return;
    focusEditOnClose.current = false;
    editRef.current?.focus();
  }, [editing]);

  if (phase === "loading") return <ProfileSkeleton />;

  if (phase === "error" || phase === "empty" || !profile) {
    return (
      <div className="mx-auto w-full max-w-[560px] px-5 py-16 text-center">
        <div className={`${card} p-8`}>
          <p role="alert" className="text-[16px] leading-[1.55] text-navy">
            {phase === "empty"
              ? "We couldn't find a Coach profile for your account."
              : "We couldn't load your Coach profile. Check your connection and try again."}
          </p>
          <button
            type="button"
            onClick={() => {
              setPhase("loading");
              void load();
            }}
            className="btn btn-primary mt-6"
          >
            Try again
          </button>
        </div>
      </div>
    );
  }

  const fields = profile.profile;
  const name = `${profile.account_name.first_name} ${profile.account_name.last_name}`.trim();
  const mark = initials(profile.account_name.first_name, profile.account_name.last_name);
  const links = fields.portfolio_links;

  return (
    <div className="rise w-full pb-16 pt-6 sm:pt-8">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div className="min-w-0">
          <p className="text-[13px] font-semibold uppercase tracking-[0.06em] text-ink">Coach workspace</p>
          <h1
            ref={headingRef}
            tabIndex={-1}
            className="mt-1 font-serif text-[32px] font-medium leading-[1.1] tracking-[-0.025em] text-navy outline-none sm:text-[40px]"
          >
            My Coach Profile
          </h1>
        </div>
        {canEdit && (
          <button
            ref={editRef}
            type="button"
            onClick={() => {
              setNotice("");
              setEditing(true);
            }}
            className="btn btn-primary gap-2"
          >
            <Icon name="edit" size={18} />
            Edit profile
          </button>
        )}
      </div>

      <div role="status" className={notice ? "mt-5" : undefined}>
        {notice && (
          <p
            className={`flex items-start gap-2.5 rounded-2xl px-4 py-3 text-[14px] font-medium leading-snug text-navy ring-1 ${
              notice === REVOKED_NOTICE ? "bg-white ring-error/40" : "bg-mint/15 ring-mint/50"
            }`}
          >
            <Icon name={notice === REVOKED_NOTICE ? "info" : "check"} size={18} className="mt-px shrink-0" />
            {notice}
          </p>
        )}
      </div>

      <div className="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        {/* Lifecycle status first in reading order: it explains a read-only profile. Increment 4 adds its actions. */}
        <div id="lifecycle" className="scroll-mt-24 lg:col-start-2 lg:row-start-1">
          <StatusPanel coach={coach} embedded />
        </div>

        <section aria-labelledby="profile-heading" className={`${card} p-6 sm:p-8 lg:col-start-1 lg:row-start-1`}>
          <h2 id="profile-heading" className="sr-only">
            Profile details
          </h2>
          <div className="flex items-center gap-5">
            <span className="inline-flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-full bg-sky-pale text-[24px] font-semibold text-navy ring-1 ring-navy/10">
              {savedUrl ? (
                // A local object URL from the owner-only endpoint; next/image adds nothing for an in-memory blob.
                // eslint-disable-next-line @next/next/no-img-element
                <img src={savedUrl} alt="Your Coach profile photo" className="size-full object-cover" />
              ) : (
                <span aria-hidden="true">{mark || <Icon name="profile" />}</span>
              )}
            </span>
            <div className="min-w-0">
              <p className="text-[20px] font-semibold text-navy wrap-anywhere">{name || "Your name"}</p>
              <p className="mt-0.5 text-[13px] leading-snug text-ink">
                Your Coach profile uses your account name.{" "}
                <GuardedLink href="/dashboard/profile" className="rounded font-semibold text-navy underline underline-offset-4">
                  Change it in My Profile
                </GuardedLink>
              </p>
            </div>
          </div>

          <dl className="mt-7 grid gap-5 border-t border-navy/8 pt-6">
            <Field term="Professional headline" value={fields.headline} />
            <Field term="Professional introduction" value={fields.introduction} />
            <Field term="Languages" value={fields.languages.map(languageLabel).join(", ")} />
            <Field term="Learning areas" value={fields.learning_areas.map(learningAreaLabel).join(", ")} />
            <div className="grid gap-1.5">
              <dt className="text-[13px] font-semibold text-ink">Subjects and skills</dt>
              <dd>
                {fields.skills.length === 0 ? (
                  <span className="text-[15px] italic text-ink">Not provided</span>
                ) : (
                  <ul aria-label="Subjects and skills" className="flex flex-wrap gap-2">
                    {fields.skills.map((skill) => (
                      <li key={skill} className="inline-flex min-h-8 max-w-full items-center rounded-full bg-sky-pale px-3.5 text-[14px] font-medium text-navy wrap-anywhere">
                        {skill}
                      </li>
                    ))}
                  </ul>
                )}
              </dd>
            </div>
            <Field term="Experience (self-reported)" value={fields.experience} />
            <Field term="Education (self-reported)" value={fields.education} />
            <Field term="Certifications (self-reported)" value={fields.certifications} />
            <div className="grid gap-1.5">
              <dt className="text-[13px] font-semibold text-ink">Portfolio or professional links (self-reported)</dt>
              <dd>
                {links.length === 0 ? (
                  <span className="text-[15px] italic text-ink">Not provided</span>
                ) : (
                  <ul className="grid gap-1.5">
                    {links.map((link) => (
                      <li key={link} className="text-[15px] leading-[1.5] wrap-anywhere">
                        {checkLink(link).ok ? (
                          <a href={link} target="_blank" rel="noopener noreferrer nofollow" className="rounded font-medium text-navy underline underline-offset-4">
                            {link}
                            <span className="sr-only"> (opens in a new tab)</span>
                          </a>
                        ) : (
                          link
                        )}
                      </li>
                    ))}
                  </ul>
                )}
              </dd>
            </div>
          </dl>
          <p className="mt-7 border-t border-navy/8 pt-5 text-[13px] leading-snug text-ink">
            Self-reported details aren&apos;t verified by BrightPath. Your Coach profile is private to you for now.
          </p>
        </section>
      </div>

      {canEdit && editing && (
        <CoachProfileEditor
          profile={profile}
          savedPhotoUrl={savedUrl}
          onSaved={(data, message) => {
            setProfile(data);
            setNotice(message || "Profile saved.");
            setEditing(false);
            returnFocus();
            // Completeness is calculated by the backend from saved data; the Dashboard reads it when opened.
            void coachStatus.refresh();
          }}
          onLatest={setProfile}
          onClose={(announce) => {
            if (announce) setNotice(announce);
            setEditing(false);
            returnFocus();
          }}
          onRevoked={() => {
            // 403 on Save: the editor is already gone, with no confirmation. Learn the current state (contracts §0.4).
            setEditing(false);
            setNotice(REVOKED_NOTICE);
            void coachStatus.refresh();
            void load();
          }}
        />
      )}
    </div>
  );
}

function Field({ term, value }: { term: string; value: string | null }) {
  const text = value?.trim() ?? "";
  return (
    <div className="grid gap-1.5">
      <dt className="text-[13px] font-semibold text-ink">{term}</dt>
      <dd className={`whitespace-pre-line text-[15px] leading-[1.6] wrap-anywhere ${text ? "text-navy" : "italic text-ink"}`}>{text || "Not provided"}</dd>
    </div>
  );
}

function ProfileSkeleton() {
  return (
    <div aria-busy="true" aria-live="polite" className="w-full pb-16 pt-6 sm:pt-8">
      <span className="sr-only">Loading your Coach profile…</span>
      <div aria-hidden="true" className="animate-pulse motion-reduce:animate-none">
        <div className="h-10 w-2/3 max-w-[420px] rounded-full bg-navy/8" />
        <div className="mt-8 grid gap-6 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
          <div className="rounded-[28px] bg-white p-8 ring-1 ring-navy/8">
            <div className="size-20 rounded-full bg-navy/8" />
            <div className="mt-6 grid gap-4">
              {[0, 1, 2, 3, 4].map((row) => (
                <div key={row} className="h-5 w-full rounded-full bg-navy/6" />
              ))}
            </div>
          </div>
          <div className="h-40 rounded-[28px] bg-white ring-1 ring-navy/8" />
        </div>
      </div>
    </div>
  );
}
