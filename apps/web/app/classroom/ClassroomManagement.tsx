"use client";

import { FormEvent, useEffect, useMemo, useState } from "react";
import { useLocale } from "../../lib/i18n";

interface Membership { status: string; institution: { id: string; name: string; status: string }; roles: string[] }
interface CurrentUser { name: string; email: string; memberships: Membership[] }
interface Option { id: string; name: string }
interface Structure { academic_years: Option[]; sessions: Option[]; classes: Array<Option & { sections: Option[] }>; subjects: Array<Option & { code: string }> }
interface Routine { id: string; academic_session: Option; class: Option; section: Option | null; subject: Option; employee: Option | null; day_of_week: number; starts_at: string; ends_at: string; room: string | null; notes: string | null; status: string }
interface Assignment { id: string; academic_session: Option; class: Option; section: Option | null; subject: Option; employee: Option | null; title: string; description: string | null; assigned_on: string; due_on: string; status: string }
interface ApiEnvelope<T> { data: T }
interface Failure { message?: string; errors?: Record<string, string[]> }

async function requestJson<T>(path: string, options: RequestInit = {}, institutionId = ""): Promise<T> {
  const response = await fetch(`/api/ems/${path}`, {
    ...options,
    headers: {
      Accept: "application/json",
      ...(options.body instanceof FormData ? {} : { "Content-Type": "application/json" }),
      ...(institutionId ? { "X-Institution-ID": institutionId } : {}),
      ...(options.headers ?? {}),
    },
  });
  const payload = await response.json().catch(() => ({}));
  if (!response.ok) {
    const failure = payload as Failure;
    throw new Error(failure.errors ? Object.values(failure.errors).flat().join(" ") : failure.message ?? `Request failed (${response.status}).`);
  }
  return payload as T;
}

export default function ClassroomManagement() {
  const { t, translateMessage, formatDate } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [structure, setStructure] = useState<Structure>({ academic_years: [], sessions: [], classes: [], subjects: [] });
  const [routines, setRoutines] = useState<Routine[]>([]);
  const [assignments, setAssignments] = useState<Assignment[]>([]);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  const activeMemberships = useMemo(
    () => (user?.memberships ?? []).filter((membership) => membership.status === "active" && membership.institution.status === "active"),
    [user],
  );
  const canManage = activeMemberships.some((membership) => membership.institution.id === institutionId && membership.roles.some((role) => role === "institution_admin" || role === "teacher"));

  useEffect(() => {
    void (async () => {
      try {
        const me = await requestJson<ApiEnvelope<CurrentUser>>("auth/me");
        setUser(me.data);
        const saved = window.localStorage.getItem("ems:selected-institution");
        const chosen = me.data.memberships.find((membership) => membership.institution.id === saved)
          ?? me.data.memberships.find((membership) => membership.status === "active" && membership.institution.status === "active");
        if (chosen) {
          setInstitutionId(chosen.institution.id);
          window.localStorage.setItem("ems:selected-institution", chosen.institution.id);
        }
      } catch (requestError) {
        setError(requestError instanceof Error ? requestError.message : "Account could not be loaded.");
      } finally {
        setLoading(false);
      }
    })();
  }, []);

  async function loadData(currentInstitutionId = institutionId) {
    if (!currentInstitutionId) return;
    setBusy(true);
    setError("");
    try {
      const [structureResponse, routineResponse, assignmentResponse] = await Promise.all([
        requestJson<ApiEnvelope<Structure>>("academic-structure", {}, currentInstitutionId),
        requestJson<ApiEnvelope<Routine[]>>("classroom/routines", {}, currentInstitutionId),
        requestJson<ApiEnvelope<Assignment[]>>("classroom/assignments", {}, currentInstitutionId),
      ]);
      setStructure(structureResponse.data);
      setRoutines(routineResponse.data);
      setAssignments(assignmentResponse.data);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Classroom data could not be loaded.");
    } finally {
      setBusy(false);
    }
  }

  useEffect(() => {
    if (institutionId) void loadData(institutionId);
  }, [institutionId]);

  async function handleLogin(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    const form = new FormData(event.currentTarget);
    try {
      const response = await fetch("/api/auth/login", {
        method: "POST",
        headers: { Accept: "application/json", "Content-Type": "application/json" },
        body: JSON.stringify({ email: form.get("email"), password: form.get("password"), device_name: "next-classroom" }),
      });
      const payload = await response.json();
      if (!response.ok) throw new Error(payload.message ?? "Sign-in failed.");
      const me = await requestJson<ApiEnvelope<CurrentUser>>("auth/me");
      setUser(me.data);
      const chosen = me.data.memberships.find((membership) => membership.status === "active" && membership.institution.status === "active");
      if (chosen) {
        setInstitutionId(chosen.institution.id);
        window.localStorage.setItem("ems:selected-institution", chosen.institution.id);
      }
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Sign-in failed.");
    } finally {
      setBusy(false);
    }
  }

  async function createRoutine(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    const form = new FormData(event.currentTarget);
    try {
      await requestJson<ApiEnvelope<Routine>>("classroom/routines", {
        method: "POST",
        body: JSON.stringify({
          academic_session_public_id: form.get("academic_session_public_id"),
          class_public_id: form.get("class_public_id"),
          section_public_id: form.get("section_public_id") || null,
          subject_public_id: form.get("subject_public_id"),
          day_of_week: Number(form.get("day_of_week")),
          starts_at: form.get("starts_at"),
          ends_at: form.get("ends_at"),
          room: form.get("room") || null,
          notes: form.get("notes") || null,
        }),
      }, institutionId);
      event.currentTarget.reset();
      setNotice(t("Routine created."));
      await loadData();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Routine could not be created.");
    } finally {
      setBusy(false);
    }
  }

  async function createAssignment(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    const form = new FormData(event.currentTarget);
    try {
      await requestJson<ApiEnvelope<Assignment>>("classroom/assignments", {
        method: "POST",
        body: JSON.stringify({
          academic_session_public_id: form.get("academic_session_public_id"),
          class_public_id: form.get("class_public_id"),
          section_public_id: form.get("section_public_id") || null,
          subject_public_id: form.get("subject_public_id"),
          title: form.get("title"),
          description: form.get("description") || null,
          assigned_on: form.get("assigned_on"),
          due_on: form.get("due_on"),
          status: form.get("status"),
        }),
      }, institutionId);
      event.currentTarget.reset();
      setNotice(t("Assignment created."));
      await loadData();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Assignment could not be created.");
    } finally {
      setBusy(false);
    }
  }

  if (loading) return <main className="student-page"><p role="status">{t("Loading EMS account…")}</p></main>;
  if (!user) return (
    <main className="student-page student-login">
      <header className="student-header"><p className="eyebrow">{t("Education Management System")}</p><h1>{t("Classroom management")}</h1></header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      <form className="student-card form-grid" onSubmit={handleLogin}>
        <label>{t("Email address")}<input name="email" required type="email" /></label>
        <label>{t("Password")}<input name="password" required type="password" /></label>
        <button disabled={busy} type="submit">{busy ? t("Signing in…") : t("Sign in")}</button>
      </form>
    </main>
  );

  const dayNames = ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"] as const;

  return (
    <main className="student-page">
      <header className="student-header">
        <p className="eyebrow">{t("Education Management System")}</p>
        <h1>{t("Classroom routines and homework")}</h1>
        {activeMemberships.length > 1 && <label>{t("Institution")}<select value={institutionId} onChange={(event) => setInstitutionId(event.target.value)}>{activeMemberships.map((membership) => <option key={membership.institution.id} value={membership.institution.id}>{membership.institution.name}</option>)}</select></label>}
      </header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      {notice && <p className="notice" role="status">{translateMessage(notice)}</p>}

      {canManage && (
        <section className="student-card">
          <h2>{t("Create routine")}</h2>
          <form className="form-grid" onSubmit={createRoutine}>
            <label>{t("Academic session")}<select name="academic_session_public_id" required><option value="">—</option>{structure.sessions.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
            <label>{t("Class")}<select name="class_public_id" required><option value="">—</option>{structure.classes.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
            <label>{t("Section")}<select name="section_public_id"><option value="">—</option>{structure.classes.flatMap((item) => item.sections.map((section) => <option key={section.id} value={section.id}>{item.name} / {section.name}</option>))}</select></label>
            <label>{t("Subject")}<select name="subject_public_id" required><option value="">—</option>{structure.subjects.map((item) => <option key={item.id} value={item.id}>{item.code} · {item.name}</option>)}</select></label>
            <label>{t("Day of week")}<select name="day_of_week" required>{dayNames.map((day, index) => <option key={day} value={index + 1}>{t(day)}</option>)}</select></label>
            <label>{t("Starts at")}<input name="starts_at" required type="time" /></label>
            <label>{t("Ends at")}<input name="ends_at" required type="time" /></label>
            <label>{t("Venue")}<input name="room" /></label>
            <label className="field-wide">{t("Instructions")}<textarea name="notes" rows={2} /></label>
            <button className="field-wide" disabled={busy} type="submit">{t("Create routine")}</button>
          </form>
        </section>
      )}

      <section className="student-card">
        <h2>{t("Class routines")}</h2>
        {routines.length === 0 ? <p>{t("No matching records.")}</p> : (
          <div className="student-table-wrap"><table className="student-table"><thead><tr><th>{t("Day")}</th><th>{t("Time")}</th><th>{t("Class")}</th><th>{t("Subject")}</th><th>{t("Venue")}</th></tr></thead><tbody>{routines.map((routine) => <tr key={routine.id}><td>{t(dayNames[routine.day_of_week - 1])}</td><td>{routine.starts_at}–{routine.ends_at}</td><td>{routine.class.name}{routine.section ? ` / ${routine.section.name}` : ""}</td><td>{routine.subject.name}</td><td>{routine.room ?? "—"}</td></tr>)}</tbody></table></div>
        )}
      </section>

      {canManage && (
        <section className="student-card">
          <h2>{t("Create assignment")}</h2>
          <form className="form-grid" onSubmit={createAssignment}>
            <label>{t("Academic session")}<select name="academic_session_public_id" required><option value="">—</option>{structure.sessions.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
            <label>{t("Class")}<select name="class_public_id" required><option value="">—</option>{structure.classes.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
            <label>{t("Section")}<select name="section_public_id"><option value="">—</option>{structure.classes.flatMap((item) => item.sections.map((section) => <option key={section.id} value={section.id}>{item.name} / {section.name}</option>))}</select></label>
            <label>{t("Subject")}<select name="subject_public_id" required><option value="">—</option>{structure.subjects.map((item) => <option key={item.id} value={item.id}>{item.code} · {item.name}</option>)}</select></label>
            <label className="field-wide">{t("Title")}<input name="title" required /></label>
            <label className="field-wide">{t("Description")}<textarea name="description" rows={3} /></label>
            <label>{t("Assigned on")}<input name="assigned_on" required type="date" /></label>
            <label>{t("Due on")}<input name="due_on" required type="date" /></label>
            <label>{t("Status")}<select name="status"><option value="draft">{t("Draft")}</option><option value="published">{t("Published")}</option><option value="closed">{t("Closed")}</option></select></label>
            <button className="field-wide" disabled={busy} type="submit">{t("Create assignment")}</button>
          </form>
        </section>
      )}

      <section className="student-card">
        <h2>{t("Homework assignments")}</h2>
        {assignments.length === 0 ? <p>{t("No matching records.")}</p> : (
          <div className="student-table-wrap"><table className="student-table"><thead><tr><th>{t("Title")}</th><th>{t("Class")}</th><th>{t("Subject")}</th><th>{t("Assigned on")}</th><th>{t("Due on")}</th><th>{t("Status")}</th></tr></thead><tbody>{assignments.map((assignment) => <tr key={assignment.id}><td>{assignment.title}</td><td>{assignment.class.name}{assignment.section ? ` / ${assignment.section.name}` : ""}</td><td>{assignment.subject.name}</td><td>{formatDate(assignment.assigned_on)}</td><td>{formatDate(assignment.due_on)}</td><td>{translateMessage(assignment.status)}</td></tr>)}</tbody></table></div>
        )}
      </section>
    </main>
  );
}
