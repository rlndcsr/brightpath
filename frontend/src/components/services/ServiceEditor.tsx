"use client";

import { useEffect, useRef, useState } from "react";
import { FieldError } from "@/components/auth/AuthField";
import { CoachGate, CoachSkeleton } from "@/components/coach/CoachGate";
import { useCoachStatus, useOneTimeNotice } from "@/components/coach/CoachStatusProvider";
import { ChoiceGroup, TagInput, TextField } from "@/components/coach/fields";
import { Icon } from "@/components/dashboard/icons";
import { GuardedLink, useNavigation, useUnsavedChanges, type SaveOutcome } from "@/components/navigation/NavigationBlocker";
import { ConfirmDialog } from "@/components/ui/Dialog";
import { alreadyCreated, ApiError, COACH_MESSAGES, servicesApi, type CoachProfile, type CoachService, type CoachStatus, type ServiceFieldKey } from "@/lib/api";
import { learningAreaLabel, LEARNING_AREAS } from "@/lib/coach/catalog";
import { normalizeSkill } from "@/lib/coach/text";
import { DURATIONS, FORMATS, formatLabel, formatMinutes, levelLabel, LEVELS, LIMITS, needsLocation } from "@/lib/services/catalog";
import {
  EMPTY_FORM,
  FIELD_ID,
  FIELD_ORDER,
  invalidValues,
  mapServiceErrors,
  OUTDATED_AREA,
  OUTDATED_LOCATION,
  publicationProblems,
  sameForm,
  skillProblem,
  toForm,
  toInput,
  unaddedSkill,
  type ServiceErrors,
  type ServiceForm,
} from "@/lib/services/form";
import { checkPrice, formatPeso } from "@/lib/services/price";
import { LocationField } from "./LocationField";
import {
  ActionMessage,
  BackToServices,
  coachLimit,
  CoachLimitNotice,
  pageHeading,
  RestrictionNotice,
  ServiceLoadError,
  ServiceNotEditable,
  ServiceNotFound,
  StatusTag,
  type Message,
} from "./ServiceNotices";
import { ServicePreview } from "./ServicePreview";
import { confirmation, failureText, isUnconfirmed, publishedMessage } from "./useServiceActions";
import { useAccessCheck, useServiceData, useServiceLocations } from "./useServiceData";

/**
 * The one editor for creating and editing a service (Feature 004 FR-018 to FR-027, FR-032, FR-053, FR-058).
 *
 * - Opening it creates nothing. The first explicit Save Draft or Publish creates the service, with a creation key that
 *   stays the same for this editor, so a repeated submission creates at most one.
 * - Saves are explicit; there is no autosave and nothing is written to browser storage.
 * - Input survives every failure, including a conflict, until the Coach loads the latest version or discards it.
 * - Publishing saves the entered information and the Published status in one request.
 * - A save that was sent can't be taken back. Leaving meanwhile waits for it or leaves it to finish, and a late answer
 *   never brings the Coach back or replaces input typed after it was sent.
 */
export function ServiceEditorPage({ serviceId = null }: { serviceId?: string | null }) {
  return (
    <CoachGate page="services">
      {(coach) => <EditorAccess key={serviceId ?? "new"} coach={coach} serviceId={serviceId} />}
    </CoachGate>
  );
}

/**
 * The editor needs `manage_services` to open. If the Coach loses it while the editor is open, the editor stays with its
 * input (FR-026): the backend refuses the save, and the limit is shown above the form.
 */
function EditorAccess({ coach, serviceId }: { coach: CoachStatus; serviceId: string | null }) {
  const [opened, setOpened] = useState(false);
  const allowed = coach.capabilities.manage_services;
  if (allowed && !opened) setOpened(true);
  if (allowed || opened) return <EditorLoader coach={coach} serviceId={serviceId} />;
  return (
    <ServiceNotEditable title={serviceId ? "You can't edit this service" : "You can't create a service"}>
      <p>{coachLimit(coach)}</p>
    </ServiceNotEditable>
  );
}

function EditorLoader({ coach, serviceId }: { coach: CoachStatus; serviceId: string | null }) {
  const { data, retry } = useServiceData(serviceId);
  if (data.phase === "loading") return <CoachSkeleton />;
  if (data.phase === "missing") return <ServiceNotFound />;
  if (data.phase !== "ready") return <ServiceLoadError onRetry={retry} />;
  if (data.service?.status === "archived") {
    return (
      <ServiceNotEditable
        title="This service is archived"
        action={
          <GuardedLink href={`/coach/services/${data.service.id}`} className="btn btn-primary">
            View the service
          </GuardedLink>
        }
      >
        <p>Archived services are read-only. You can view it, but you can&apos;t edit, publish or restore it.</p>
      </ServiceNotEditable>
    );
  }
  return <Editor coach={coach} existing={data.service} profile={data.profile} />;
}

type Busy = null | "save" | "publish" | "load";
type Summary = "save" | "publish";

function Editor({ coach, existing, profile }: { coach: CoachStatus; existing: CoachService | null; profile: CoachProfile }) {
  const { forceNavigate, isWaiting } = useNavigation();
  const { flash } = useCoachStatus();
  const checkAccess = useAccessCheck();
  const { message: arrival } = useOneTimeNotice("service");

  const [saved, setSaved] = useState(existing);
  const [base, setBase] = useState<ServiceForm>(() => (existing ? toForm(existing) : EMPTY_FORM));
  const [form, setForm] = useState(base);
  /** Typed into the skill field but not added: part of the unsaved input, and never saved as it is. */
  const [skillText, setSkillText] = useState("");
  const [creationKey] = useState(() => crypto.randomUUID());
  const [stage, setStage] = useState<"edit" | "preview">("edit");
  const [errors, setErrors] = useState<ServiceErrors>({});
  const [summary, setSummary] = useState<Summary | null>(null);
  const [message, setMessage] = useState<Message | null>(arrival ? { text: arrival, tone: "success" } : null);
  const [conflict, setConflict] = useState<string | null>(null);
  /** The last save or publication had no clear answer, so a conflict after it may be the Coach's own change. */
  const [unconfirmed, setUnconfirmed] = useState(false);
  const [busy, setBusy] = useState<Busy>(null);
  const [confirming, setConfirming] = useState(false);
  const [confirmingLoad, setConfirmingLoad] = useState(false);
  const busyRef = useRef<Busy>(null);
  const flight = useRef<Promise<SaveOutcome> | null>(null);
  /** False once the Coach is gone, by any route; true again after React's development remount. */
  const here = useRef(true);
  /** What the save in flight has sent. */
  const sentForm = useRef(form);
  /** Set when the Coach chose to leave while a save was in flight: the form as it was after discarding. */
  const [left, setLeft] = useState<ServiceForm | null>(null);
  const leftWith = useRef<ServiceForm | null>(null);
  /** The page is about to be replaced by the saved service's own page, so nothing more can be entered here. */
  const [closing, setClosing] = useState(false);
  const input = useRef({ form, skillText });
  const summaryRef = useRef<HTMLDivElement>(null);
  const conflictRef = useRef<HTMLDivElement>(null);
  const headingRef = useRef<HTMLHeadingElement>(null);
  const pendingFocus = useRef<"summary" | "conflict" | "heading" | null>(null);

  useEffect(() => {
    input.current = { form, skillText };
  });
  useEffect(() => {
    here.current = true;
    return () => {
      here.current = false;
    };
  }, []);

  const faceToFace = needsLocation(form.delivery_format);
  const { state: locations, retry: retryLocations } = useServiceLocations(faceToFace);
  const declaredAreas = profile.profile.learning_areas;
  const problems = publicationProblems(form, { declaredAreas, locations: locations.areas, locationsFailed: locations.phase === "error" });
  const needed = FIELD_ORDER.filter((f) => problems[f]);
  const outdated = [problems.learning_area, problems.location].filter((text) => text === OUTDATED_AREA || text === OUTDATED_LOCATION);

  const status = saved?.status ?? null;
  const published = status === "published";
  const dirty = !sameForm(form, base) || normalizeSkill(skillText) !== "";
  const working = busy !== null;
  const saveLabel = saved && status !== "draft" ? "Save Changes" : "Save Draft";
  const publishLabel = status === "unpublished" ? "Republish" : "Publish";
  const canPublish = coach.capabilities.publish_services && !published && !saved?.restriction;

  useUnsavedChanges(dirty || (busy === "save" && !left), {
    save: async () => (await save(true)) === "saved",
    discard: () => {
      leftWith.current = flight.current ? base : null;
      setLeft(leftWith.current);
      setForm(base);
      setSkillText("");
    },
    inFlight: () => flight.current,
    hasNewer: () => changedSince(sentForm.current),
    focusProblem: () => (summaryRef.current ?? conflictRef.current ?? document.getElementById("action-message"))?.focus(),
  });

  // Focus follows the result of an action: the error summary, the conflict or the heading of the other view.
  useEffect(() => {
    const target = pendingFocus.current;
    if (!target) return;
    pendingFocus.current = null;
    if (target === "heading") window.scrollTo({ top: 0 });
    ({ summary: summaryRef, conflict: conflictRef, heading: headingRef })[target].current?.focus();
  });

  /** Whether anything was entered after `sent`. Saving is refused while the skill field holds text, so any text is newer. */
  const changedSince = (sent: ServiceForm) => !sameForm(input.current.form, sent) || normalizeSkill(input.current.skillText) !== "";

  function setBusyState(next: Busy) {
    busyRef.current = next;
    setBusy(next);
  }

  function set<K extends ServiceFieldKey>(key: K, value: ServiceForm[K]) {
    setForm((f) => ({ ...f, [key]: value }));
    setMessage(null);
    setErrors((e) => {
      const next = { ...e };
      delete next[key];
      if (key === "delivery_format") delete next.location;
      return next;
    });
  }

  function showStage(next: "edit" | "preview") {
    pendingFocus.current = "heading";
    setStage(next);
  }

  function showErrors(found: ServiceErrors, attempted: Summary) {
    pendingFocus.current = "summary";
    setErrors(found);
    setSummary(attempted);
    setMessage(null);
    setStage("edit");
  }

  /** Takes the backend-confirmed service as the new saved version. With `sent`, input typed after that stays, unsaved. */
  function adopt(service: CoachService, sent?: ServiceForm) {
    const next = toForm(service);
    setSaved(service);
    setBase(next);
    setForm((current) => (sent && !sameForm(current, sent) ? current : next));
    if (!sent) setSkillText("");
    setUnconfirmed(false);
    setErrors({});
    setSummary(null);
    setConflict(null);
  }

  /** Save Draft or Save Changes. `leaving` is the unsaved-changes dialog, which navigates on its own. */
  function save(leaving = false): Promise<SaveOutcome> {
    if (busyRef.current) return Promise.resolve("failed");
    const found = { ...(published ? problems : invalidValues(form)), ...unaddedSkill(skillText) };
    if (Object.keys(found).length > 0) {
      showErrors(found, "save");
      return Promise.resolve("failed");
    }
    setBusyState("save");
    leftWith.current = null;
    setLeft(null);
    sentForm.current = form;
    const sending = send(leaving).finally(() => {
      if (flight.current === sending) flight.current = null;
    });
    flight.current = sending;
    return sending;
  }

  async function send(leaving: boolean): Promise<SaveOutcome> {
    setMessage(null);
    try {
      const { message: text, data } = saved
        ? await servicesApi.update(saved.id, { revision: saved.revision, fields: toInput(form) })
        : await servicesApi.create({ creation_key: creationKey, intent: "draft", fields: toInput(form) });
      if (!here.current || leftWith.current) {
        // Still here only if leaving failed, for example Sign Out: keep what was entered since.
        adopt(data, leftWith.current ?? form);
        setBusyState(null);
        return "saved";
      }
      const newer = changedSince(form);
      if (!existing && !newer && !leaving && !isWaiting()) {
        // The new service has its own address, so a refresh opens the saved service.
        setClosing(true);
        flash({ page: "service", text });
        forceNavigate(`/coach/services/${data.id}/edit`);
        return "saved";
      }
      adopt(data, form);
      setMessage({ text: newer ? `${text} What you entered while it was saving isn't saved yet.` : text, tone: "success" });
      setBusyState(null);
      return newer ? "changed" : "saved";
    } catch (error) {
      try {
        if (here.current && !leftWith.current) await handleFailure(error, "save");
      } finally {
        setBusyState(null);
      }
      return "failed";
    }
  }

  function askToPublish() {
    if (busyRef.current) return;
    const found = { ...problems, ...unaddedSkill(skillText) };
    if (Object.keys(found).length > 0) return showErrors(found, "publish");
    setConfirming(true);
  }

  async function publish() {
    if (busyRef.current) return;
    setBusyState("publish");
    setMessage(null);
    try {
      const { data } = saved
        ? await servicesApi.publish(saved.id, { revision: saved.revision, fields: toInput(form) })
        : await servicesApi.create({ creation_key: creationKey, intent: "publish", fields: toInput(form) });
      // Published, but the Coach has left meanwhile (browser Back): stay where they are.
      if (!here.current) return;
      flash({ page: "service", text: publishedMessage });
      forceNavigate(`/coach/services/${data.id}`);
    } catch (error) {
      setConfirming(false);
      try {
        if (here.current) await handleFailure(error, "publish");
      } finally {
        setBusyState(null);
      }
    }
  }

  /** Explains a refused or failed request. The input always stays. */
  async function handleFailure(error: unknown, attempted: Summary) {
    const created = error instanceof ApiError ? alreadyCreated(error) : null;
    if (created) {
      // An earlier submission succeeded with other information: continue from it, with the current input unsaved.
      setSaved(created);
      setUnconfirmed(false);
      setBase(toForm(created));
      return setMessage({ text: failureText(error, ""), tone: "error" });
    }
    if (error instanceof ApiError && error.status === 422) {
      const { fields, other } = mapServiceErrors(error.body.errors);
      if (Object.keys(fields).length > 0) return showErrors(fields, attempted);
      return setMessage({ text: other.join(" ") || (error.body.message ?? "Some details couldn't be saved."), tone: "error" });
    }
    if (error instanceof ApiError && error.status === 409 && saved) {
      pendingFocus.current = "conflict";
      setStage("edit");
      return setConflict(error.body.message ?? COACH_MESSAGES.stale);
    }
    if (error instanceof ApiError && (error.status === 401 || error.status === 403) && !(await checkAccess())) return;
    if (isUnconfirmed(error)) setUnconfirmed(true);
    setMessage({
      text: failureText(
        error,
        `We couldn't confirm whether your service was ${attempted === "save" ? "saved" : "published"}. Your entries are still here. Check your connection, then try again: it won't be ${attempted === "save" ? "saved" : "published"} twice.`,
      ),
      tone: "error",
    });
  }

  /** Replaces the unsaved input with the latest saved version, after a conflict (FR-023). */
  async function loadLatest() {
    if (busyRef.current || !saved) return;
    setBusyState("load");
    try {
      const { data } = await servicesApi.get(saved.id);
      if (!here.current) return;
      if (data.status === "archived") return forceNavigate(`/coach/services/${data.id}`);
      adopt(data);
      setMessage({ text: "The latest saved version is loaded.", tone: "success" });
    } catch (error) {
      if (error instanceof ApiError && (error.status === 401 || error.status === 403) && !(await checkAccess())) return;
      setMessage({ text: "We couldn't load the latest version. Check your connection and try again.", tone: "error" });
    } finally {
      setBusyState(null);
      setConfirmingLoad(false);
    }
  }

  const saveButton = (
    <button type="button" onClick={() => void save()} aria-disabled={working || undefined} className={`btn w-full aria-disabled:cursor-progress aria-disabled:opacity-80 ${canPublish ? "btn-secondary" : "btn-primary"}`}>
      {busy === "save" ? "Saving…" : saveLabel}
    </button>
  );
  const publishButton = canPublish && (
    <button type="button" onClick={askToPublish} aria-disabled={working || undefined} className="btn btn-primary w-full aria-disabled:cursor-progress aria-disabled:opacity-80">
      {publishLabel}
    </button>
  );

  const copy = confirmation("publish", status);
  const publishDialog = (
    <ConfirmDialog
      open={confirming}
      title={copy.title}
      description={
        <>
          <p className="font-semibold text-navy wrap-anywhere">{form.title.trim()}</p>
          <p className="mt-2">{copy.text}</p>
        </>
      }
      confirmLabel={copy.confirm}
      busyLabel={copy.busy}
      cancelLabel="Cancel"
      busy={busy === "publish"}
      onConfirm={() => void publish()}
      onCancel={() => setConfirming(false)}
    />
  );

  if (stage === "preview") {
    return (
      <div className="w-full max-w-[880px] pb-16 pt-6 sm:pt-8">
        <h1 ref={headingRef} tabIndex={-1} className={pageHeading}>
          Preview of your changes
        </h1>
        <p className="mt-2 max-w-[640px] text-pretty text-[15.5px] leading-[1.55] text-ink">
          {dirty
            ? "This shows what is in the editor now, including changes you haven't saved. Previewing saves and publishes nothing."
            : "This shows what is in the editor now. You have no unsaved changes."}
        </p>
        <ActionMessage message={message} className="mt-5" />
        {outdated.length > 0 && (
          <div className="surface mt-5 px-5 py-4 text-[13.5px] leading-snug">
            <p className="font-semibold text-navy">To correct</p>
            <ul className="mt-1 list-disc space-y-0.5 pl-5 text-ink">
              {outdated.map((text) => (
                <li key={text}>{text}</li>
              ))}
            </ul>
          </div>
        )}
        <div className="mt-6">
          <ServicePreview form={form} profile={profile} />
        </div>
        <div className="mt-6 flex flex-col-reverse gap-3 border-t border-navy/8 pt-6 sm:flex-row sm:justify-between">
          <button type="button" onClick={() => showStage("edit")} className="btn btn-secondary">
            <Icon name="chevronLeft" size={18} />
            Back to editing
          </button>
          <div className="flex flex-col-reverse gap-3 sm:flex-row [&>button]:sm:w-auto">
            {saveButton}
            {publishButton}
          </div>
        </div>
        {publishDialog}
      </div>
    );
  }

  const listed = FIELD_ORDER.filter((f) => errors[f]);
  const price = checkPrice(form.price);
  const undeclared = form.learning_area !== "" && !declaredAreas.includes(form.learning_area);
  const areaOptions = LEARNING_AREAS.filter((a) => declaredAreas.includes(a.code) || a.code === form.learning_area || a.code === base.learning_area);

  const actions = (
    <div className="flex flex-col gap-2.5">
      {publishButton}
      {saveButton}
      <button type="button" onClick={() => showStage("preview")} className="btn btn-secondary w-full">
        Preview
      </button>
      <GuardedLink href="/coach/services" className="btn btn-ghost w-full">
        Cancel
      </GuardedLink>
    </div>
  );

  return (
    <div className="w-full pb-16 pt-6 sm:pt-8">
      <BackToServices />
      <div className="mt-6 max-w-[680px]">
        <h1 ref={headingRef} tabIndex={-1} className={pageHeading}>
          {existing ? "Edit service" : "Create a service"}
        </h1>
        <p className="mt-2 text-pretty text-[15.5px] leading-[1.55] text-ink">
          Describe one learning service. Every service is a one-on-one session with one fixed duration.{" "}
          {published ? "Saved changes to a published service apply at once." : "You can save a draft with just a title and finish it later."}
        </p>
      </div>

      <CoachLimitNotice coach={coach} className="mt-5" />
      <RestrictionNotice restriction={saved?.restriction ?? null} className="mt-5" />
      {saved?.restriction && (
        <p className="mt-2 text-[14px] leading-snug text-ink">You can still edit it, but you can&apos;t publish it while it is restricted. Saving changes doesn&apos;t remove the restriction.</p>
      )}

      {/* Nothing can be typed while the entries are being replaced, because it would be lost. */}
      <div inert={closing || busy === "load"} className="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px] lg:gap-x-10">
        <form
          noValidate
          aria-label={existing ? "Edit service" : "Create a service"}
          aria-busy={working || undefined}
          onSubmit={(e) => {
            // Enter in a text field saves; it never publishes.
            e.preventDefault();
            void save();
          }}
          className="min-w-0"
        >
          <ActionMessage message={message} className="mb-6" />
          {conflict && (
            <div ref={conflictRef} tabIndex={-1} role="alert" className="mb-6 scroll-mt-24 rounded-xl border border-error/40 bg-white px-4 py-3 text-[14px] leading-snug text-navy outline-none">
              <p className="font-semibold text-error">{conflict === COACH_MESSAGES.stale ? (unconfirmed ? "This service has changed since you opened it." : "This service was changed somewhere else.") : conflict}</p>
              {conflict === COACH_MESSAGES.stale || !saved ? (
                <>
                  <p className="mt-1">
                    {unconfirmed ? "Your last attempt may have been saved after all. This one wasn't, and your entries are still here." : "Nothing was saved, and your entries are still here."}{" "}
                    Loading the latest version replaces the changes you haven&apos;t saved.
                  </p>
                  <button type="button" onClick={() => (dirty ? setConfirmingLoad(true) : void loadLatest())} aria-disabled={working || undefined} className="btn btn-secondary mt-3 aria-disabled:cursor-progress">
                    {busy === "load" ? "Loading…" : "Load latest version"}
                  </button>
                </>
              ) : (
                <>
                  <p className="mt-1">Nothing was saved. The service is now read-only: you can view it, but you can&apos;t edit it.</p>
                  <GuardedLink href={`/coach/services/${saved.id}`} className="btn btn-secondary mt-3">
                    View the service
                  </GuardedLink>
                </>
              )}
            </div>
          )}
          {summary && listed.length > 0 && (
            <div ref={summaryRef} tabIndex={-1} role="alert" className="mb-6 scroll-mt-24 rounded-xl border border-error bg-white px-4 py-3 text-[14px] text-navy outline-none">
              <p className="font-semibold text-error">
                {summary === "publish" ? "This service can't be published yet. Nothing was saved." : "Your changes weren't saved. Check these details:"}
              </p>
              <ul className="mt-1.5 list-disc space-y-0.5 pl-5">
                {listed.map((f) => (
                  <li key={f}>
                    <FieldLink field={f}>{errors[f]}</FieldLink>
                  </li>
                ))}
              </ul>
              {published && saved && (
                <p className="mt-2">
                  A published service must stay complete. To save it with details missing,{" "}
                  <GuardedLink href={`/coach/services/${saved.id}`} className="font-semibold underline">
                    unpublish it first
                  </GuardedLink>
                  .
                </p>
              )}
            </div>
          )}

          <div className="space-y-6">
            <FormSection id="basics" title="Basic information" description="What you teach and what a session covers.">
              <TextField id={FIELD_ID.title} label="Service title" value={form.title} onChange={(v) => set("title", v)} count={LIMITS.title.max} hint="5 to 80 characters. Needed for every save." error={errors.title} />
              <div>
                <label htmlFor={FIELD_ID.learning_area} className="block text-[14px] font-semibold text-navy">
                  Learning area
                </label>
                <select
                  id={FIELD_ID.learning_area}
                  value={form.learning_area}
                  onChange={(e) => set("learning_area", e.target.value)}
                  aria-invalid={errors.learning_area ? true : undefined}
                  aria-describedby={`${FIELD_ID.learning_area}-hint${errors.learning_area ? ` ${FIELD_ID.learning_area}-error` : ""}`}
                  className="field mt-2 h-11 px-3"
                >
                  <option value="">Choose a learning area</option>
                  {areaOptions.map((a) => (
                    <option key={a.code} value={a.code}>
                      {a.label}
                      {declaredAreas.includes(a.code) ? "" : " (not on your Coach profile)"}
                    </option>
                  ))}
                </select>
                <p id={`${FIELD_ID.learning_area}-hint`} className={`mt-2 text-[13px] leading-snug ${undeclared && !errors.learning_area ? "font-medium text-warning" : "text-ink"}`}>
                  {undeclared && !errors.learning_area ? OUTDATED_AREA : "The areas on your Coach profile."}{" "}
                  <GuardedLink href="/coach/profile" className="font-semibold text-navy underline underline-offset-2">
                    Open My Coach Profile
                  </GuardedLink>
                </p>
                <FieldError id={`${FIELD_ID.learning_area}-error`} message={errors.learning_area} />
              </div>
              <TextField
                id={FIELD_ID.description}
                label="Service description"
                value={form.description}
                onChange={(v) => set("description", v)}
                hint="What happens in a session and who it is for, in at least 40 characters. Don't include an address or exact meeting place."
                count={LIMITS.description.max}
                multiline
                rows={6}
                error={errors.description}
              />
              <div>
                <TagInput
                  id={FIELD_ID.skills}
                  label="Skills or topics covered"
                  hint={`Press Enter or Add after each one, up to ${LIMITS.skills.max}.`}
                  maxLength={LIMITS.skill.max}
                  disabled={form.skills.length >= LIMITS.skills.max && !skillText}
                  error={errors.skills}
                  text={skillText}
                  onText={(text) => {
                    setSkillText(text);
                    setMessage(null);
                    setErrors((e) => ({ ...e, skills: undefined }));
                  }}
                  onAdd={(value) => {
                    const problem = skillProblem(form.skills, value);
                    if (!problem) set("skills", [...form.skills, value]);
                    return problem;
                  }}
                />
                {form.skills.length > 0 && (
                  <ul aria-label="Added skills and topics" className="mt-3 flex flex-wrap gap-2">
                    {form.skills.map((s) => (
                      <li key={s} className="tag pr-1 wrap-anywhere">
                        {s}
                        <button
                          type="button"
                          onClick={() => {
                            set("skills", form.skills.filter((x) => x !== s));
                            // The button is gone, so focus goes back to the entry field once it is enabled again.
                            requestAnimationFrame(() => document.getElementById(FIELD_ID.skills)?.focus());
                          }}
                          aria-label={`Remove ${s}`}
                          className="inline-flex size-6 shrink-0 items-center justify-center rounded-full text-navy/70 hover:bg-navy/10 hover:text-navy"
                        >
                          <Icon name="close" size={14} />
                        </button>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            </FormSection>

            <FormSection id="experience" title="Learning experience" description="Who the service suits and what Learners work towards.">
              <ChoiceGroup id={FIELD_ID.experience_level} legend="Experience level" error={errors.experience_level}>
                {LEVELS.map((l) => (
                  <ChoicePill key={l.code} name="service-level" checked={form.experience_level === l.code} onChange={() => set("experience_level", l.code)}>
                    {l.label}
                  </ChoicePill>
                ))}
              </ChoiceGroup>
              <TextField
                id={FIELD_ID.outcomes}
                label="Learning outcomes"
                value={form.outcomes}
                onChange={(v) => set("outcomes", v)}
                hint={`One per line, up to ${LIMITS.outcomes.max}, each 5 to 200 characters. They are shown as objectives, not guaranteed results.`}
                multiline
                rows={5}
                error={errors.outcomes}
              />
              <TextField
                id={FIELD_ID.preparation}
                label="Prerequisites and preparation (optional)"
                value={form.preparation}
                onChange={(v) => set("preparation", v)}
                hint="Anything Learners should know, bring or do beforehand. Don't include an address or exact meeting place."
                count={LIMITS.preparation.max}
                multiline
                rows={3}
                error={errors.preparation}
              />
            </FormSection>

            <FormSection id="session" title="Session details" description="How each one-on-one session runs, and for how long.">
              <ChoiceGroup id={FIELD_ID.delivery_format} legend="Session format" error={errors.delivery_format}>
                {FORMATS.map((f) => (
                  <ChoicePill key={f.code} name="service-format" checked={form.delivery_format === f.code} onChange={() => set("delivery_format", f.code)}>
                    {f.label}
                  </ChoicePill>
                ))}
              </ChoiceGroup>
              {faceToFace && (
                <LocationField id={FIELD_ID.location} value={form.location} onChange={(v) => set("location", v)} state={locations} onRetry={retryLocations} error={errors.location} />
              )}
              {form.delivery_format === "online" && base.location && (
                <p className="text-[13.5px] leading-snug text-ink">An Online service has no location. Saving this change removes the saved one.</p>
              )}
              <ChoiceGroup id={FIELD_ID.duration_minutes} legend="Session duration" error={errors.duration_minutes}>
                {DURATIONS.map((m) => (
                  <ChoicePill key={m} name="service-duration" checked={form.duration_minutes === m} onChange={() => set("duration_minutes", m)}>
                    {formatMinutes(m)}
                  </ChoicePill>
                ))}
              </ChoiceGroup>
            </FormSection>

            <FormSection id="pricing" title="Pricing" description="One price for one session of the duration above.">
              <div>
                <label htmlFor={FIELD_ID.price} className="block text-[14px] font-semibold text-navy">
                  Price per session (PHP)
                </label>
                <div className="relative mt-2 max-w-[260px]">
                  <span aria-hidden="true" className="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-[15px] font-medium text-ink">
                    ₱
                  </span>
                  <input
                    id={FIELD_ID.price}
                    type="text"
                    inputMode="decimal"
                    autoComplete="off"
                    value={form.price}
                    onChange={(e) => set("price", e.target.value)}
                    aria-invalid={errors.price ? true : undefined}
                    aria-describedby={`${FIELD_ID.price}-hint${errors.price ? ` ${FIELD_ID.price}-error` : ""}`}
                    className="field h-11 pl-8 pr-3.5 tabular-nums"
                  />
                </div>
                <p id={`${FIELD_ID.price}-hint`} className="mt-2 text-[13px] leading-snug text-ink">
                  From ₱1 to ₱100,000, with up to two decimals. This is your listed price, not what you would receive.
                </p>
                <FieldError id={`${FIELD_ID.price}-error`} message={errors.price} />
              </div>
            </FormSection>

            <div className="lg:hidden">{actions}</div>
          </div>
        </form>

        <aside aria-labelledby="summary-heading" className="lg:sticky lg:top-24">
          <div className="surface p-6">
            <div className="flex items-center justify-between gap-3">
              <h2 id="summary-heading" className="text-[15px] font-semibold text-navy">
                Service summary
              </h2>
              {status ? <StatusTag status={status} /> : <span className="tag tag-muted">Not saved</span>}
            </div>
            <p className="mt-3 line-clamp-3 font-serif text-[20px] font-medium leading-snug tracking-[-0.015em] text-navy wrap-anywhere">
              {form.title.trim() || <span className="text-ink">Untitled service</span>}
            </p>
            <dl className="mt-4 divide-y divide-navy/10 text-[14px]">
              <SummaryRow label="Learning area" value={form.learning_area ? learningAreaLabel(form.learning_area) : ""} />
              <SummaryRow label="Level" value={levelLabel(form.experience_level)} />
              <SummaryRow label="Format" value={formatLabel(form.delivery_format)} />
              <SummaryRow label="Duration" value={form.duration_minutes ? formatMinutes(form.duration_minutes) : ""} />
              <SummaryRow label="Price" value={price.ok ? formatPeso(price.value) : ""} />
            </dl>
            {needed.length > 0 && (
              <div className="mt-4 rounded-xl bg-canvas px-4 py-3 text-[13.5px] leading-snug">
                <p className="font-semibold text-navy">{published ? "Needed to stay published" : "Needed before you can publish"}</p>
                <ul className="mt-1.5 list-disc space-y-1 pl-4 text-ink">
                  {needed.map((f) => (
                    <li key={f}>
                      <FieldLink field={f}>{problems[f]}</FieldLink>
                    </li>
                  ))}
                </ul>
              </div>
            )}
            <div className="mt-5 hidden lg:block">{actions}</div>
          </div>
        </aside>
      </div>
      {publishDialog}
      <ConfirmDialog
        open={confirmingLoad}
        title="Load the latest version?"
        description={<p>The changes you haven&apos;t saved will be discarded and replaced with the latest saved version.</p>}
        confirmLabel="Discard and load"
        busyLabel="Loading…"
        cancelLabel="Keep my changes"
        busy={busy === "load"}
        onConfirm={() => void loadLatest()}
        onCancel={() => setConfirmingLoad(false)}
      />
    </div>
  );
}

/** Moves focus to a field without changing the address, so unsaved input is never at risk. */
function FieldLink({ field, children }: { field: ServiceFieldKey; children: React.ReactNode }) {
  return (
    <a
      href={`#${FIELD_ID[field]}`}
      onClick={(e) => {
        e.preventDefault();
        const control = document.getElementById(FIELD_ID[field]);
        // Without places to choose from, the location is disabled: loading them again or another format is what helps.
        const target = control?.matches(":disabled") ? (document.getElementById(`${FIELD_ID.location}-retry`) ?? document.getElementById(FIELD_ID.delivery_format)) : control;
        target?.scrollIntoView({ block: "center" });
        target?.focus({ preventScroll: true });
      }}
      className="underline"
    >
      {children}
    </a>
  );
}

function FormSection({ id, title, description, children }: { id: string; title: string; description: string; children: React.ReactNode }) {
  return (
    <section aria-labelledby={`${id}-heading`} className="surface p-6 sm:p-7">
      <h2 id={`${id}-heading`} className="font-serif text-[22px] font-medium tracking-[-0.02em] text-navy">
        {title}
      </h2>
      <p className="mt-1 text-[14px] leading-snug text-ink">{description}</p>
      <div className="mt-5 space-y-6">{children}</div>
    </section>
  );
}

function SummaryRow({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex items-baseline justify-between gap-4 py-2.5">
      <dt className="text-ink">{label}</dt>
      <dd className={`text-right ${value ? "font-medium text-navy" : "text-ink"}`}>{value || "Not set"}</dd>
    </div>
  );
}

/** A single-choice pill: a native radio (visually hidden) inside its label. */
function ChoicePill({ name, checked, onChange, children }: { name: string; checked: boolean; onChange: () => void; children: React.ReactNode }) {
  return (
    <label
      className={`inline-flex h-10 cursor-pointer items-center rounded-full border px-4 text-[14px] font-medium transition-colors duration-150 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-navy motion-reduce:transition-none ${
        checked ? "border-navy bg-navy text-white" : "border-navy/20 bg-white text-navy hover:border-navy/45"
      }`}
    >
      <input type="radio" name={name} checked={checked} onChange={onChange} className="sr-only" />
      {checked && <Icon name="check" size={15} className="-ml-1 mr-1.5" />}
      {children}
    </label>
  );
}
