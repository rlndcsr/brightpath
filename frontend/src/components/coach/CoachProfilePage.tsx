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
 *   `#lifecycle` anchor is where the Paused banner leads; the lifecycle actions (`LifecyclePanel`) live there.
 * - The Edit button exists only when the backend says so (`capabilities.edit_profile` and a non-read-only profile).
 *   The read-only modes (deactivated, suspended, ineligible) show no Edit button and no restriction details.
 * - Edit permission revoked (ui-routes §6.1): a 403 on Save or a refreshed state without `edit_profile` closes the
 *   editor without its confirmation and drops the input.
 */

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
        <div className="surface p-8">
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
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="min-w-0">
          <h1
            ref={headingRef}
            tabIndex={-1}
            className="font-serif text-[34px] font-medium leading-[1.08] tracking-[-0.025em] text-navy outline-none sm:text-[40px]"
          >
            My Coach Profile
          </h1>
          <p className="mt-1.5 flex items-center gap-1.5 text-[14px] text-ink">
            <Icon name="lock" size={16} className="shrink-0 text-navy/55" />
            Private to you. Learners can&apos;t see it yet.
          </p>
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
            className={`flex items-start gap-2.5 rounded-xl border px-4 py-3 text-[14px] font-medium leading-snug text-navy ${
              notice === REVOKED_NOTICE ? "border-error/40 bg-white" : "border-mint/50 bg-mint/12"
            }`}
          >
            <Icon name={notice === REVOKED_NOTICE ? "info" : "check"} size={18} className={`mt-px shrink-0 ${notice === REVOKED_NOTICE ? "text-error" : "text-success"}`} />
            {notice}
          </p>
        )}
      </div>

      <div className="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)]">
        {/* Lifecycle status first in reading order: it explains a read-only profile and holds the lifecycle actions. */}
        <div id="lifecycle" className="scroll-mt-24 lg:sticky lg:top-24 lg:col-start-2 lg:row-start-1">
          <StatusPanel coach={coach} embedded />
        </div>

        <section aria-labelledby="profile-heading" className="surface overflow-hidden lg:col-start-1 lg:row-start-1">
          <h2 id="profile-heading" className="sr-only">
            Profile details
          </h2>
          {/* Identity: photo, name and headline, as a learner would first meet the Coach. */}
          <div className="flex flex-col gap-5 border-b border-navy/8 bg-gradient-to-b from-sky-pale/45 to-white px-6 pb-6 pt-7 sm:flex-row sm:items-center sm:px-8">
            <span className="inline-flex size-24 shrink-0 items-center justify-center overflow-hidden rounded-full bg-white font-serif text-[30px] font-semibold text-navy shadow-[0_0_0_1px_rgb(27_37_80/0.1),0_0_0_5px_#fff,0_0_0_6px_var(--color-sun)]">
              {savedUrl ? (
                // A local object URL from the owner-only endpoint; next/image adds nothing for an in-memory blob.
                // eslint-disable-next-line @next/next/no-img-element
                <img src={savedUrl} alt="Your Coach profile photo" className="size-full object-cover" />
              ) : (
                <span aria-hidden="true">{mark || <Icon name="profile" />}</span>
              )}
            </span>
            <div className="min-w-0">
              <p className="font-serif text-[28px] font-medium leading-[1.12] tracking-[-0.02em] text-navy wrap-anywhere">{name || "Your name"}</p>
              <dl>
                <div>
                  <dt className="sr-only">Professional headline</dt>
                  <dd
                    className={`mt-1 max-w-[60ch] whitespace-pre-line text-[16px] leading-[1.5] wrap-anywhere ${fields.headline?.trim() ? "text-navy/85" : "italic text-ink"}`}
                  >
                    {fields.headline?.trim() || "Not provided"}
                  </dd>
                </div>
              </dl>
              <p className="mt-2 text-[13px] leading-snug text-ink">
                Your Coach profile uses your account name.{" "}
                <GuardedLink href="/dashboard/profile" className="rounded font-semibold text-navy underline decoration-navy/40 underline-offset-4 hover:decoration-navy">
                  Change it in My Profile
                </GuardedLink>
              </p>
            </div>
          </div>

          <div className="divide-y divide-navy/8 px-6 sm:px-8">
            <dl className="grid gap-5 py-6 sm:grid-cols-2">
              <Field term="Languages" value={fields.languages.map(languageLabel).join(", ")} />
              <Field term="Learning areas" value={fields.learning_areas.map(learningAreaLabel).join(", ")} />
            </dl>
            <dl className="py-6">
              <Field term="Professional introduction" value={fields.introduction} prose />
            </dl>
            <dl className="grid gap-2.5 py-6">
              <dt className={TERM}>Subjects and skills</dt>
              <dd>
                {fields.skills.length === 0 ? (
                  <span className="text-[15px] italic text-ink">Not provided</span>
                ) : (
                  <ul aria-label="Subjects and skills" className="flex flex-wrap gap-1.5">
                    {fields.skills.map((skill) => (
                      <li key={skill} className="tag min-h-8 px-3 text-[14px] wrap-anywhere">
                        {skill}
                      </li>
                    ))}
                  </ul>
                )}
              </dd>
            </dl>
            {/* Self-reported background: each label carries the "Self-reported" marker; nothing here is verified. */}
            <dl className="grid gap-6 py-6">
              <Field term="Experience" selfReported value={fields.experience} />
              <Field term="Education" selfReported value={fields.education} />
              <Field term="Certifications" selfReported value={fields.certifications} />
              <div className="grid gap-1.5">
                <dt className={TERM}>
                  Portfolio or professional links <SelfReported />
                </dt>
                <dd>
                  {links.length === 0 ? (
                    <span className="text-[15px] italic text-ink">Not provided</span>
                  ) : (
                    <ul className="grid gap-1.5">
                      {links.map((link) => (
                        <li key={link} className="text-[15px] leading-[1.5] wrap-anywhere">
                          {checkLink(link).ok ? (
                            <a
                              href={link}
                              target="_blank"
                              rel="noopener noreferrer nofollow"
                              className="inline-flex items-center gap-1.5 rounded font-medium text-navy underline decoration-navy/40 underline-offset-4 hover:decoration-navy"
                            >
                              <Icon name="link" size={16} className="shrink-0 text-navy/60" />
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
          </div>
          <p className="flex items-start gap-2 border-t border-navy/8 bg-canvas/70 px-6 py-4 text-[13px] leading-snug text-ink sm:px-8">
            <Icon name="info" size={16} className="mt-px shrink-0 text-navy/55" />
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

const TERM = "flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] font-semibold text-ink";

/** "(self-reported)" stays in the label's text; sighted users see it as a quiet tag. */
function SelfReported() {
  return (
    <span className="tag tag-muted min-h-5 px-2 text-[12px] font-medium">
      <span className="sr-only">(</span>self-reported<span className="sr-only">)</span>
    </span>
  );
}

function Field({ term, value, selfReported, prose }: { term: string; value: string | null; selfReported?: boolean; prose?: boolean }) {
  const text = value?.trim() ?? "";
  return (
    <div className="grid min-w-0 content-start gap-1.5">
      <dt className={TERM}>
        {term}
        {selfReported && (
          <>
            {" "}
            <SelfReported />
          </>
        )}
      </dt>
      <dd
        className={`max-w-[68ch] whitespace-pre-line wrap-anywhere ${prose ? "text-[16px] leading-[1.65]" : "text-[15px] leading-[1.6]"} ${text ? "text-navy" : "italic text-ink"}`}
      >
        {text || "Not provided"}
      </dd>
    </div>
  );
}

function ProfileSkeleton() {
  return (
    <div aria-busy="true" aria-live="polite" className="w-full pb-16 pt-6 sm:pt-8">
      <span className="sr-only">Loading your Coach profile…</span>
      <div aria-hidden="true" className="animate-pulse motion-reduce:animate-none">
        <div className="h-10 w-2/3 max-w-[420px] rounded-lg bg-navy/8" />
        <div className="mt-8 grid gap-6 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
          <div className="surface p-8">
            <div className="size-20 rounded-full bg-navy/8" />
            <div className="mt-6 grid gap-4">
              {[0, 1, 2, 3, 4].map((row) => (
                <div key={row} className="h-5 w-full rounded-md bg-navy/6" />
              ))}
            </div>
          </div>
          <div className="surface h-40" />
        </div>
      </div>
    </div>
  );
}
