"use client";

import { FormEvent, useCallback, useEffect, useMemo, useState } from "react";
import { useLocale } from "../../lib/i18n";

interface Membership {
  status: string;
  institution: { id: string; name: string; status: string };
  roles: string[];
}
interface CurrentUser {
  name: string;
  email: string;
  memberships: Membership[];
}
interface AcademicOption { id: string; name: string }
interface AcademicYearOption extends AcademicOption { status: string }
interface AcademicSessionOption extends AcademicOption { status: string }
interface AcademicClassOption extends AcademicOption { status: string; sections: Array<AcademicOption & { status: string }> }
interface AcademicSubjectOption extends AcademicOption { code: string; status: string }
interface AcademicStructure {
  academic_years: AcademicYearOption[];
  sessions: AcademicSessionOption[];
  classes: AcademicClassOption[];
  subjects: AcademicSubjectOption[];
}
interface Examination {
  id: string;
  name: string;
  exam_type: string;
  starts_on: string;
  ends_on: string;
  status: string;
  instructions: string | null;
  academic_year: { id: string; name: string } | null;
  academic_session: { id: string; name: string } | null;
  subjects?: Array<{
    id: string;
    subject: AcademicOption;
    class: AcademicOption;
    section: AcademicOption | null;
    full_marks: number;
    pass_marks: number;
  }>;
  schedules?: Array<{
    id: string;
    subject: string;
    class: string;
    section: string | null;
    exam_date: string;
    starts_at: string;
    ends_at: string;
    venue: string | null;
    status: string;
  }>;
}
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

export default function ExaminationManagement() {
  const { t, translateMessage, formatDate, formatNumber } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [structure, setStructure] = useState<AcademicStructure>({ academic_years: [], sessions: [], classes: [], subjects: [] });
  const [exams, setExams] = useState<Examination[]>([]);
  const [selected, setSelected] = useState<Examination | null>(null);
  const [marks, setMarks] = useState<any[]>([]);
  const [marksSubject, setMarksSubject] = useState("");
  const [preview, setPreview] = useState<any[]>([]);
  const [report, setReport] = useState<any | null>(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  const activeMemberships = useMemo(
    () => (user?.memberships ?? []).filter((membership) => membership.status === "active" && membership.institution.status === "active"),
    [user],
  );
  const isAdmin = useMemo(() => activeMemberships.some((membership) => membership.institution.id === institutionId && membership.roles.includes("institution_admin")), [activeMemberships, institutionId]);

  const loadExams = useCallback(async () => {
    if (!institutionId) return;
    const response = await requestJson<ApiEnvelope<Examination[]> & { meta: unknown }>("examinations", {}, institutionId);
    setExams(response.data);
  }, [institutionId]);

  useEffect(() => {
    void (async () => {
      try {
        const me = await requestJson<ApiEnvelope<CurrentUser>>("auth/me");
        setUser(me.data);
        const saved = window.localStorage.getItem("ems:selected-institution");
        const first = me.data.memberships.find((membership) => membership.status === "active" && membership.institution.status === "active");
        const chosen = me.data.memberships.find((membership) => membership.institution.id === saved) ?? first;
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

  useEffect(() => {
    if (!institutionId) return;
    void (async () => {
      try {
        const [structureResponse, examResponse] = await Promise.all([
          requestJson<ApiEnvelope<AcademicStructure>>("academic-structure", {}, institutionId),
          requestJson<ApiEnvelope<Examination[]> & { meta: unknown }>("examinations", {}, institutionId),
        ]);
        setStructure(structureResponse.data);
        setExams(examResponse.data);
      } catch (requestError) {
        setError(requestError instanceof Error ? requestError.message : "Examination data could not be loaded.");
      }
    })();
  }, [institutionId]);

  async function handleLogin(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    try {
      const form = new FormData(event.currentTarget);
      const response = await fetch("/api/auth/login", {
        method: "POST",
        headers: { Accept: "application/json", "Content-Type": "application/json" },
        body: JSON.stringify({ email: form.get("email"), password: form.get("password"), device_name: "next-examinations" }),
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

  async function openExam(id: string) {
    setBusy(true);
    setError("");
    try {
      const response = await requestJson<ApiEnvelope<Examination>>(`examinations/${encodeURIComponent(id)}`, {}, institutionId);
      setSelected(response.data);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Examination could not be loaded.");
    } finally {
      setBusy(false);
    }
  }

  async function createExam(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!institutionId) return;
    setBusy(true);
    setError("");
    const form = new FormData(event.currentTarget);
    try {
      await requestJson<ApiEnvelope<Examination>>("examinations", {
        method: "POST",
        body: JSON.stringify({
          academic_year_public_id: form.get("academic_year_public_id"),
          academic_session_public_id: form.get("academic_session_public_id") || null,
          name: form.get("name"),
          exam_type: form.get("exam_type"),
          starts_on: form.get("starts_on"),
          ends_on: form.get("ends_on"),
          status: form.get("status"),
          instructions: form.get("instructions") || null,
        }),
      }, institutionId);
      event.currentTarget.reset();
      setNotice(t("Examination created."));
      await loadExams();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Examination could not be created.");
    } finally {
      setBusy(false);
    }
  }

  async function configureSubject(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selected) return;
    setBusy(true);
    setError("");
    const form = new FormData(event.currentTarget);
    try {
      await requestJson<ApiEnvelope<unknown>>(`examinations/${selected.id}/subjects`, {
        method: "POST",
        body: JSON.stringify({
          academic_class_public_id: form.get("academic_class_public_id"),
          academic_section_public_id: form.get("academic_section_public_id") || null,
          subject_public_id: form.get("subject_public_id"),
          full_marks: Number(form.get("full_marks")),
          pass_marks: Number(form.get("pass_marks")),
          theory_marks: form.get("theory_marks") ? Number(form.get("theory_marks")) : null,
          practical_marks: form.get("practical_marks") ? Number(form.get("practical_marks")) : null,
          internal_marks: form.get("internal_marks") ? Number(form.get("internal_marks")) : null,
          is_compulsory: form.get("is_compulsory") === "on",
        }),
      }, institutionId);
      setNotice(t("Examination subject configured."));
      await openExam(selected.id);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Subject could not be configured.");
    } finally {
      setBusy(false);
    }
  }

  async function createSchedule(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selected) return;
    setBusy(true);
    setError("");
    const form = new FormData(event.currentTarget);
    try {
      await requestJson<ApiEnvelope<unknown>>(`examinations/${selected.id}/schedules`, {
        method: "POST",
        body: JSON.stringify({
          examination_subject_public_id: form.get("examination_subject_public_id"),
          exam_date: form.get("exam_date"),
          starts_at: form.get("starts_at"),
          ends_at: form.get("ends_at"),
          venue: form.get("venue") || null,
          instructions: form.get("instructions") || null,
        }),
      }, institutionId);
      setNotice(t("Examination schedule saved."));
      await openExam(selected.id);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Schedule could not be saved.");
    } finally {
      setBusy(false);
    }
  }

  async function loadMarks(subjectId: string) {
    if (!selected) return;
    setMarksSubject(subjectId);
    setBusy(true);
    setError("");
    try {
      const response = await requestJson<ApiEnvelope<{ data: any[] }>>(`examinations/${selected.id}/subjects/${subjectId}/marks`, {}, institutionId);
      setMarks(response.data.data);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Marks could not be loaded.");
    } finally {
      setBusy(false);
    }
  }

  async function downloadMarkSheet() {
    if (!selected || !marksSubject) return;
    setBusy(true);
    setError("");
    try {
      const response = await fetch(`/api/ems/examinations/${selected.id}/subjects/${marksSubject}/marks/pdf`, {
        headers: { Accept: "application/pdf" },
        cache: "no-store",
      });
      if (!response.ok) throw new Error("Mark sheet PDF export failed.");
      const blob = await response.blob();
      const url = URL.createObjectURL(blob);
      const anchor = document.createElement("a");
      anchor.href = url;
      anchor.download = `mark-sheet-${selected.name}-${marksSubject}.pdf`;
      anchor.click();
      URL.revokeObjectURL(url);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Mark sheet PDF export failed.");
    } finally {
      setBusy(false);
    }
  }

  async function saveMarks() {
    if (!selected || !marksSubject) return;
    setBusy(true);
    setError("");
    try {
      await requestJson<ApiEnvelope<unknown>>(`examinations/${selected.id}/subjects/${marksSubject}/marks`, {
        method: "PUT",
        body: JSON.stringify({
          items: marks.map((row) => ({
            student_enrollment_public_id: row.enrollment_id,
            marks_obtained: row.result_status === "present" ? (row.marks_obtained === "" ? null : Number(row.marks_obtained)) : null,
            result_status: row.result_status,
            remarks: row.remarks || null,
          })),
        }),
      }, institutionId);
      setNotice(t("Marks saved."));
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Marks could not be saved.");
    } finally {
      setBusy(false);
    }
  }

  async function marksAction(action: "submit" | "approve" | "reject") {
    if (!selected || !marksSubject) return;
    setBusy(true);
    setError("");
    try {
      if (action === "submit") {
        await requestJson<ApiEnvelope<unknown>>(`examinations/${selected.id}/subjects/${marksSubject}/marks/submit`, { method: "POST", body: "{}" }, institutionId);
      } else {
        const reason = action === "reject" ? window.prompt(t("Correction reason")) : null;
        if (action === "reject" && !reason?.trim()) return;
        await requestJson<ApiEnvelope<unknown>>(`examinations/${selected.id}/subjects/${marksSubject}/marks/decide`, {
          method: "POST",
          body: JSON.stringify({ decision: action === "approve" ? "approve" : "reject", reason }),
        }, institutionId);
      }
      setNotice(action === "submit" ? t("Marks submitted for review.") : action === "approve" ? t("Marks approved.") : t("Marks rejected."));
      await loadMarks(marksSubject);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Marks action failed.");
    } finally {
      setBusy(false);
    }
  }

  async function calculate() {
    if (!selected) return;
    setBusy(true);
    setError("");
    try {
      await requestJson<ApiEnvelope<unknown>>(`examinations/${selected.id}/calculate`, { method: "POST", body: "{}" }, institutionId);
      const response = await requestJson<any>(`examinations/${selected.id}/preview`, {}, institutionId);
      setPreview(response.data);
      setNotice(t("Results calculated."));
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Results could not be calculated.");
    } finally {
      setBusy(false);
    }
  }

  async function publish() {
    if (!selected || !window.confirm(t("Publish these calculated results?"))) return;
    setBusy(true);
    setError("");
    try {
      await requestJson<ApiEnvelope<unknown>>(`examinations/${selected.id}/publish`, { method: "POST", body: "{}" }, institutionId);
      setNotice(t("Results published."));
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Results could not be published.");
    } finally {
      setBusy(false);
    }
  }

  async function loadReport() {
    if (!selected) return;
    setBusy(true);
    setError("");
    try {
      const response = await requestJson<ApiEnvelope<any>>(`examinations/${selected.id}/report`, {}, institutionId);
      setReport(response.data);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Report could not be loaded.");
    } finally {
      setBusy(false);
    }
  }

  if (loading) return <main className="student-page"><p role="status">{t("Loading EMS account…")}</p></main>;
  if (!user) return (
    <main className="student-page student-login">
      <header className="student-header"><p className="eyebrow">{t("Education Management System")}</p><h1>{t("Examination management")}</h1></header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      <form className="student-card form-grid" onSubmit={handleLogin}>
        <label>{t("Email address")}<input name="email" required type="email" /></label>
        <label>{t("Password")}<input name="password" required type="password" /></label>
        <button disabled={busy} type="submit">{busy ? t("Signing in…") : t("Sign in")}</button>
      </form>
    </main>
  );

  return (
    <main className="student-page">
      <header className="student-header">
        <p className="eyebrow">{t("Education Management System")}</p>
        <h1>{t("Examinations and results")}</h1>
        {activeMemberships.length > 1 && (
          <label>{t("Institution")}
            <select value={institutionId} onChange={(event) => setInstitutionId(event.target.value)}>
              {activeMemberships.map((membership) => <option key={membership.institution.id} value={membership.institution.id}>{membership.institution.name}</option>)}
            </select>
          </label>
        )}
      </header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      {notice && <p className="notice" role="status">{translateMessage(notice)}</p>}

      {isAdmin && (
        <section className="student-card">
          <h2>{t("Create examination")}</h2>
          <form className="form-grid" onSubmit={createExam}>
            <label>{t("Academic year")}<select name="academic_year_public_id" required><option value="">—</option>{structure.academic_years.map((year) => <option key={year.id} value={year.id}>{year.name}</option>)}</select></label>
            <label>{t("Academic session")}<select name="academic_session_public_id"><option value="">—</option>{structure.sessions.map((session) => <option key={session.id} value={session.id}>{session.name}</option>)}</select></label>
            <label>{t("Examination name")}<input name="name" required /></label>
            <label>{t("Examination type")}<select name="exam_type" required>{["Class test","Monthly examination","Half-yearly examination","Annual examination","Model test","Practical examination","Madrasa examination"].map((type) => <option key={type} value={type}>{translateMessage(type)}</option>)}</select></label>
            <label>{t("Start date")}<input name="starts_on" required type="date" /></label>
            <label>{t("End date")}<input name="ends_on" required type="date" /></label>
            <label>{t("Status")}<select name="status"><option value="draft">{t("Pending")}</option><option value="active">{t("Active")}</option><option value="inactive">{t("Inactive")}</option><option value="completed">{t("Completed")}</option></select></label>
            <label className="field-wide">{t("Instructions")}<textarea name="instructions" rows={3} /></label>
            <div className="field-wide"><button disabled={busy} type="submit">{t("Create examination")}</button></div>
          </form>
        </section>
      )}

      <section className="student-card">
        <h2>{t("Examination")}</h2>
        {exams.length === 0 ? <p>{t("No matching records.")}</p> : (
          <div className="student-table-wrap"><table className="student-table"><thead><tr><th>{t("Name")}</th><th>{t("Examination type")}</th><th>{t("Dates")}</th><th>{t("Status")}</th><th>{t("Action")}</th></tr></thead><tbody>
            {exams.map((exam) => <tr key={exam.id}><td>{exam.name}</td><td>{translateMessage(exam.exam_type)}</td><td>{formatDate(exam.starts_on)} – {formatDate(exam.ends_on)}</td><td>{translateMessage(exam.status)}</td><td><button className="link-button" type="button" onClick={() => void openExam(exam.id)}>{t("View")}</button></td></tr>)}
          </tbody></table></div>
        )}
      </section>

      {selected && (
        <>
          <section className="student-card">
            <h2>{selected.name}</h2>
            <p>{selected.academic_year?.name} · {selected.academic_session?.name ?? t("All sessions")} · {translateMessage(selected.status)}</p>
            {isAdmin && (
              <div className="form-grid">
                <form className="field-wide form-grid" onSubmit={configureSubject}>
                  <h3 className="field-wide">{t("Configure subjects")}</h3>
                  <label>{t("Class")}<select name="academic_class_public_id" required><option value="">—</option>{structure.classes.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                  <label>{t("Section")}<select name="academic_section_public_id"><option value="">—</option>{structure.classes.flatMap((item) => item.sections.map((section) => <option key={section.id} value={section.id}>{item.name} / {section.name}</option>))}</select></label>
                  <label>{t("Subject")}<select name="subject_public_id" required><option value="">—</option>{structure.subjects.map((item) => <option key={item.id} value={item.id}>{item.code} · {item.name}</option>)}</select></label>
                  <label>{t("Full marks")}<input name="full_marks" min="0.01" required step="0.01" type="number" /></label>
                  <label>{t("Pass marks")}<input name="pass_marks" min="0" required step="0.01" type="number" /></label>
                  <label>{t("Theory marks")}<input name="theory_marks" min="0" step="0.01" type="number" /></label>
                  <label>{t("Practical marks")}<input name="practical_marks" min="0" step="0.01" type="number" /></label>
                  <label>{t("Internal marks")}<input name="internal_marks" min="0" step="0.01" type="number" /></label>
                  <label>{t("Compulsory")}<input name="is_compulsory" defaultChecked type="checkbox" /></label>
                  <button className="field-wide" disabled={busy} type="submit">{t("Configure subjects")}</button>
                </form>
                <form className="field-wide form-grid" onSubmit={createSchedule}>
                  <h3 className="field-wide">{t("Schedule")}</h3>
                  <label>{t("Subject")}<select name="examination_subject_public_id" required><option value="">—</option>{(selected.subjects ?? []).map((subject) => <option key={subject.id} value={subject.id}>{subject.subject.name} · {subject.class.name}</option>)}</select></label>
                  <label>{t("Exam date")}<input name="exam_date" required type="date" /></label>
                  <label>{t("Starts at")}<input name="starts_at" required type="time" /></label>
                  <label>{t("Ends at")}<input name="ends_at" required type="time" /></label>
                  <label>{t("Venue")}<input name="venue" /></label>
                  <label className="field-wide">{t("Instructions")}<textarea name="instructions" rows={2} /></label>
                  <button className="field-wide" disabled={busy} type="submit">{t("Schedule")}</button>
                </form>
              </div>
            )}
            {(selected.subjects ?? []).length > 0 && (
              <div className="student-table-wrap"><table className="student-table"><thead><tr><th>{t("Subject")}</th><th>{t("Class")}</th><th>{t("Section")}</th><th>{t("Full marks")}</th><th>{t("Pass marks")}</th></tr></thead><tbody>{selected.subjects?.map((subject) => <tr key={subject.id}><td>{subject.subject.name}</td><td>{subject.class.name}</td><td>{subject.section?.name ?? "—"}</td><td>{formatNumber(subject.full_marks)}</td><td>{formatNumber(subject.pass_marks)}</td></tr>)}</tbody></table></div>
            )}
            {(selected.schedules ?? []).length > 0 && (
              <ul className="plain-list">{selected.schedules?.map((schedule) => <li key={schedule.id}>{schedule.subject} · {schedule.class}{schedule.section ? ` / ${schedule.section}` : ""} · {formatDate(schedule.exam_date)} · {schedule.starts_at}–{schedule.ends_at}{schedule.venue ? ` · ${schedule.venue}` : ""}</li>)}</ul>
            )}
          </section>

          <section className="student-card">
            <h2>{t("Marks entry")}</h2>
            <label>{t("Subject")}<select value={marksSubject} onChange={(event) => void loadMarks(event.target.value)}><option value="">—</option>{(selected.subjects ?? []).map((subject) => <option key={subject.id} value={subject.id}>{subject.subject.name} · {subject.class.name}</option>)}</select></label>
            {marks.length > 0 && (
              <>
                <div className="student-table-wrap"><table className="student-table"><thead><tr><th>{t("Roll")}</th><th>{t("Student ID")}</th><th>{t("Name")}</th><th>{t("Result")}</th><th>{t("Marks obtained")}</th><th>{t("Remarks")}</th></tr></thead><tbody>{marks.map((row, index) => (
                  <tr key={row.enrollment_id}><td>{row.roll_number}</td><td>{row.student_number}</td><td>{row.student_name}</td><td><select value={row.result_status} onChange={(event) => setMarks((items) => items.map((item, i) => i === index ? { ...item, result_status: event.target.value } : item))}><option value="present">{t("Present")}</option><option value="absent">{t("Absent")}</option><option value="exempt">{t("Exempt")}</option></select></td><td><input disabled={row.result_status !== "present"} min="0" step="0.01" type="number" value={row.marks_obtained ?? ""} onChange={(event) => setMarks((items) => items.map((item, i) => i === index ? { ...item, marks_obtained: event.target.value } : item))} /></td><td><input value={row.remarks ?? ""} onChange={(event) => setMarks((items) => items.map((item, i) => i === index ? { ...item, remarks: event.target.value } : item))} /></td></tr>
                ))}</tbody></table></div>
                <div className="inline-actions"><button disabled={busy} type="button" onClick={() => void saveMarks()}>{t("Save")}</button><button disabled={busy} type="button" onClick={() => void marksAction("submit")}>{t("Submit for review")}</button>{isAdmin && <><button disabled={busy} type="button" onClick={() => void marksAction("approve")}>{t("Approve marks")}</button><button className="button-danger" disabled={busy} type="button" onClick={() => void marksAction("reject")}>{t("Reject marks")}</button></>}</div>
                <div className="inline-actions"><button className="button-secondary" disabled={busy} type="button" onClick={() => void downloadMarkSheet()}>{t("Download mark sheet PDF")}</button></div>
              </>
            )}
          </section>

          {isAdmin && (
            <section className="student-card">
              <h2>{t("Result calculation")}</h2>
              <div className="inline-actions"><button disabled={busy} type="button" onClick={() => void calculate()}>{t("Calculate results")}</button><button disabled={busy} type="button" onClick={() => void loadReport()}>{t("Load report")}</button><button disabled={busy} type="button" onClick={() => void publish()}>{t("Publish results")}</button></div>
              {preview.length > 0 && <div className="student-table-wrap"><table className="student-table"><thead><tr><th>{t("Student")}</th><th>{t("Total obtained")}</th><th>{t("Total full marks")}</th><th>{t("Overall percentage")}</th><th>{t("Overall grade")}</th><th>{t("GPA")}</th><th>{t("Pass / fail")}</th></tr></thead><tbody>{preview.map((row) => <tr key={row.id}><td>{row.student.full_name}</td><td>{formatNumber(row.total_obtained)}</td><td>{formatNumber(row.total_full_marks)}</td><td>{formatNumber(row.percentage)}%</td><td>{row.overall_grade ?? "—"}</td><td>{row.gpa === null ? "—" : formatNumber(row.gpa)}</td><td>{translateMessage(row.pass_fail_status)}</td></tr>)}</tbody></table></div>}
              {report && <div className="student-card"><h3>{t("Examination statistics")}</h3><p>{t("Participating students")}: {formatNumber(report.statistics.participating_students)}</p><p>{t("Passed students")}: {formatNumber(report.statistics.passed_students)}</p><p>{t("Failed students")}: {formatNumber(report.statistics.failed_students)}</p><p>{t("Pass percentage")}: {formatNumber(report.statistics.pass_percentage)}%</p><p>{t("Missing marks")}: {formatNumber(report.statistics.missing_marks)}</p></div>}
            </section>
          )}
        </>
      )}
    </main>
  );
}
