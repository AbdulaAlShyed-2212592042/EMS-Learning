"use client";

import { FormEvent, useCallback, useEffect, useMemo, useState } from "react";
import { useLocale, type TranslationKey } from "../../lib/i18n";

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

interface ApiEnvelope<T> {
  data: T;
  meta?: Record<string, unknown>;
}

interface Failure {
  message?: string;
  errors?: Record<string, string[]>;
}

interface AcademicOption {
  id: string;
  name: string;
}

interface AcademicStructure {
  sessions: AcademicOption[];
  classes: Array<AcademicOption & { sections: AcademicOption[] }>;
}

type AttendanceStatus = "present" | "absent" | "late";
type AttendanceScope = "student" | "employee";

interface StudentAttendanceRow {
  student_id: string;
  student_number: string;
  full_name: string;
  full_name_bn: string | null;
  roll_number: string;
  status: AttendanceStatus | null;
  remarks: string | null;
}

interface EmployeeAttendanceRow {
  employee_id: string;
  employee_number: string;
  full_name: string;
  full_name_bn: string | null;
  designation: string;
  status: AttendanceStatus | null;
  remarks: string | null;
}

interface AttendanceReport {
  scope: AttendanceScope;
  from: string;
  to: string;
  summary: Array<{ date: string; status: AttendanceStatus; count: number }>;
  absent: {
    data: Array<Record<string, string | null>>;
    meta: { current_page: number; last_page: number; total: number };
  };
}

async function requestJson<T>(
  path: string,
  options: { method?: string; body?: unknown } = {},
  institutionId?: string,
): Promise<T> {
  const headers = new Headers({ Accept: "application/json" });
  if (institutionId) headers.set("X-Institution-ID", institutionId);
  if (options.body !== undefined) headers.set("Content-Type", "application/json");
  const response = await fetch(`/api/ems/${path}`, {
    method: options.method ?? "GET",
    headers,
    body: options.body === undefined ? undefined : JSON.stringify(options.body),
    cache: "no-store",
  });
  const text = await response.text();
  let payload: unknown = {};
  if (text) {
    try {
      payload = JSON.parse(text);
    } catch {
      throw new Error(`The EMS API returned an unreadable response (${response.status}).`);
    }
  }
  if (!response.ok) {
    const failure = payload as Failure;
    throw new Error(
      (failure.errors ? Object.values(failure.errors).flat().join(" ") : "")
      || failure.message
      || `The EMS API request failed (${response.status}).`,
    );
  }
  return payload as T;
}

function localDate(date: Date): string {
  const month = String(date.getMonth() + 1).padStart(2, "0");
  const day = String(date.getDate()).padStart(2, "0");
  return `${date.getFullYear()}-${month}-${day}`;
}

function today(): string {
  return localDate(new Date());
}

function statusOptions(t: (key: TranslationKey) => string) {
  return (
    <>
      <option value="">{t("Not marked")}</option>
      <option value="present">{t("Present")}</option>
      <option value="absent">{t("Absent")}</option>
      <option value="late">{t("Late")}</option>
    </>
  );
}

export default function AttendanceManagement() {
  const { t, translateMessage, formatDate, formatNumber } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [structure, setStructure] = useState<AcademicStructure>({ sessions: [], classes: [] });
  const [scope, setScope] = useState<AttendanceScope>("student");
  const [attendanceDate, setAttendanceDate] = useState(today);
  const [sessionId, setSessionId] = useState("");
  const [classId, setClassId] = useState("");
  const [sectionId, setSectionId] = useState("");
  const [studentRows, setStudentRows] = useState<StudentAttendanceRow[]>([]);
  const [employeeRows, setEmployeeRows] = useState<EmployeeAttendanceRow[]>([]);
  const [report, setReport] = useState<AttendanceReport | null>(null);
  const [reportFrom, setReportFrom] = useState(today);
  const [reportTo, setReportTo] = useState(today);
  const [reportPage, setReportPage] = useState(1);
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(true);
  const [rosterLoading, setRosterLoading] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  const activeMemberships = useMemo(
    () => (user?.memberships ?? []).filter(
      (membership) => membership.status === "active" && membership.institution.status === "active",
    ),
    [user],
  );
  const membership = activeMemberships.find((item) => item.institution.id === institutionId);
  const canManage = membership?.roles.some(
    (role) => role === "institution_admin" || role === "teacher",
  ) ?? false;
  const selectedClass = structure.classes.find((item) => item.id === classId);

  const loadUser = useCallback(async (): Promise<boolean> => {
    try {
      const response = await requestJson<ApiEnvelope<CurrentUser>>("auth/me");
      setUser(response.data);
      setError("");
      return true;
    } catch (requestError) {
      setUser(null);
      const message = requestError instanceof Error ? requestError.message : "Could not load the account.";
      if (!message.toLowerCase().includes("unauthenticated")) setError(message);
      return false;
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadUser();
  }, [loadUser]);

  useEffect(() => {
    if (!activeMemberships.length) {
      setInstitutionId("");
      return;
    }
    const saved = window.localStorage.getItem("ems:selected-institution");
    const match = activeMemberships.find((item) => item.institution.id === saved);
    setInstitutionId(match?.institution.id ?? activeMemberships[0].institution.id);
  }, [activeMemberships]);

  const loadStructure = useCallback(async () => {
    if (!institutionId) return;
    try {
      const response = await requestJson<ApiEnvelope<AcademicStructure>>(
        "academic-structure",
        {},
        institutionId,
      );
      setStructure(response.data);
      setSessionId((current) => response.data.sessions.some((item) => item.id === current)
        ? current
        : response.data.sessions[0]?.id ?? "");
      setClassId((current) => response.data.classes.some((item) => item.id === current)
        ? current
        : response.data.classes[0]?.id ?? "");
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not load academic classes.");
    }
  }, [institutionId]);

  useEffect(() => {
    if (institutionId && canManage) {
      window.localStorage.setItem("ems:selected-institution", institutionId);
      void loadStructure();
    }
  }, [institutionId, canManage, loadStructure]);

  const loadRoster = useCallback(async () => {
    if (!institutionId || !canManage || !attendanceDate) return;
    setRosterLoading(true);
    setError("");
    try {
      if (scope === "employee") {
        const response = await requestJson<ApiEnvelope<EmployeeAttendanceRow[]> & { meta: { total: number; marked: number } }>(
          `attendance/employees?attendance_date=${encodeURIComponent(attendanceDate)}`,
          {},
          institutionId,
        );
        setEmployeeRows(response.data);
      } else {
        if (!sessionId || !classId) {
          setStudentRows([]);
          return;
        }
        const params = new URLSearchParams({
          attendance_date: attendanceDate,
          academic_session_id: sessionId,
          class_id: classId,
        });
        if (sectionId) params.set("section_id", sectionId);
        const response = await requestJson<ApiEnvelope<StudentAttendanceRow[]>>(
          `attendance/students?${params.toString()}`,
          {},
          institutionId,
        );
        setStudentRows(response.data);
      }
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not load attendance.");
    } finally {
      setRosterLoading(false);
    }
  }, [institutionId, canManage, attendanceDate, scope, sessionId, classId, sectionId]);

  useEffect(() => {
    void loadRoster();
  }, [loadRoster]);

  async function handleLogin(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    const data = new FormData(event.currentTarget);
    try {
      const response = await fetch("/api/auth/login", {
        method: "POST",
        headers: { Accept: "application/json", "Content-Type": "application/json" },
        body: JSON.stringify({
          email: data.get("email"),
          password: data.get("password"),
          device_name: "ems-web",
        }),
      });
      if (!response.ok) {
        const failure = (await response.json()) as Failure;
        throw new Error(failure.message ?? "Sign-in failed.");
      }
      if (!(await loadUser())) {
        throw new Error("Sign-in succeeded, but the account profile could not be loaded.");
      }
      setNotice("Signed in successfully.");
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Sign-in failed.");
    } finally {
      setBusy(false);
    }
  }

  async function handleLogout() {
    setBusy(true);
    setError("");
    try {
      const response = await fetch("/api/auth/logout", {
        method: "POST",
        headers: { Accept: "application/json" },
      });
      if (!response.ok) {
        const failure = (await response.json()) as Failure;
        throw new Error(failure.message ?? "Sign out failed.");
      }
      setUser(null);
      setInstitutionId("");
      window.localStorage.removeItem("ems:selected-institution");
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Sign out failed.");
    } finally {
      setBusy(false);
    }
  }

  async function saveAttendance() {
    if (!institutionId) return;
    const records = scope === "student"
      ? studentRows.filter((row) => row.status !== null).map((row) => ({
          student_public_id: row.student_id,
          status: row.status,
          remarks: row.remarks,
        }))
      : employeeRows.filter((row) => row.status !== null).map((row) => ({
          employee_public_id: row.employee_id,
          status: row.status,
          remarks: row.remarks,
        }));
    if (!records.length) {
      setError("Select an attendance status for at least one person before saving.");
      return;
    }
    const body = scope === "student"
      ? {
          attendance_date: attendanceDate,
          academic_session_id: sessionId,
          class_id: classId,
          section_id: sectionId || null,
          records,
        }
      : { attendance_date: attendanceDate, records };
    setBusy(true);
    setError("");
    setNotice("");
    try {
      const response = await requestJson<ApiEnvelope<unknown> & { meta: { recorded: number } }>(
        `attendance/${scope === "student" ? "students" : "employees"}`,
        { method: "PUT", body },
        institutionId,
      );
      setNotice(`Saved attendance for ${response.meta.recorded} record(s).`);
      await loadRoster();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not save attendance.");
    } finally {
      setBusy(false);
    }
  }

  async function loadReport(page = 1) {
    if (!institutionId) return;
    const params = new URLSearchParams({ scope, from: reportFrom, to: reportTo, page: String(page) });
    if (scope === "student") {
      if (sessionId) params.set("academic_session_id", sessionId);
      if (classId) params.set("class_id", classId);
      if (sectionId) params.set("section_id", sectionId);
    }
    setBusy(true);
    setError("");
    try {
      const response = await requestJson<ApiEnvelope<AttendanceReport>>(
        `attendance/reports?${params.toString()}`,
        {},
        institutionId,
      );
      setReport(response.data);
      setReportPage(page);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not load attendance report.");
    } finally {
      setBusy(false);
    }
  }

  async function downloadReport(format: "pdf" | "xlsx") {
    if (!institutionId) return;
    const params = new URLSearchParams({
      institution_id: institutionId,
      scope,
      from: reportFrom,
      to: reportTo,
    });
    if (scope === "student") {
      if (sessionId) params.set("academic_session_id", sessionId);
      if (classId) params.set("class_id", classId);
      if (sectionId) params.set("section_id", sectionId);
    }
    setBusy(true);
    setError("");
    try {
      const response = await fetch(`/api/ems/attendance/reports/export.${format}?${params}`, {
        headers: { Accept: format === "pdf" ? "application/pdf" : "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" },
        cache: "no-store",
      });
      if (!response.ok) {
        throw new Error(`Attendance ${format.toUpperCase()} export failed.`);
      }
      const blob = await response.blob();
      const url = URL.createObjectURL(blob);
      const anchor = document.createElement("a");
      anchor.href = url;
      anchor.download = `ems-attendance-${scope}-${reportFrom}-${reportTo}.${format}`;
      anchor.click();
      URL.revokeObjectURL(url);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Attendance export failed.");
    } finally {
      setBusy(false);
    }
  }

  function setStatus(personId: string, status: AttendanceStatus | "") {
    if (scope === "student") {
      setStudentRows((rows) => rows.map((row) => row.student_id === personId
        ? { ...row, status: status || null }
        : row));
    } else {
      setEmployeeRows((rows) => rows.map((row) => row.employee_id === personId
        ? { ...row, status: status || null }
        : row));
    }
  }

  function setRemarks(personId: string, remarks: string) {
    if (scope === "student") {
      setStudentRows((rows) => rows.map((row) => row.student_id === personId ? { ...row, remarks } : row));
    } else {
      setEmployeeRows((rows) => rows.map((row) => row.employee_id === personId ? { ...row, remarks } : row));
    }
  }

  if (loading) {
    return <main className="student-page"><p role="status">{t("Loading EMS account…")}</p></main>;
  }

  if (!user) {
    return (
      <main className="student-page student-login">
        <header className="student-header">
          <p className="eyebrow">{t("Education Management System")}</p>
          <h1>{t("Attendance management")}</h1>
          <p>{t("Sign in with an institution administrator or teacher account.")}</p>
        </header>
        {error && <p className="student-alert student-alert-error" role="alert">{translateMessage(error)}</p>}
        <form className="student-card form-grid" onSubmit={(event) => void handleLogin(event)}>
          <label>{t("Email address")}<input autoComplete="username" name="email" required type="email" /></label>
          <label>{t("Password")}<input autoComplete="current-password" name="password" required type="password" /></label>
          <button disabled={busy} type="submit">{busy ? t("Signing in…") : t("Sign in")}</button>
        </form>
      </main>
    );
  }

  return (
    <main className="student-page attendance-page">
      <header className="student-topbar">
        <div>
          <p className="eyebrow">{t("Education Management System")}</p>
          <h1>{t("Attendance management")}</h1>
          <p>{t("Mark student and employee attendance; review daily and monthly absences.")}</p>
        </div>
        <div className="student-account">
          <span>{user.name} · {user.email}</span>
          <button className="button-secondary" disabled={busy} onClick={() => void handleLogout()} type="button">{t("Sign out")}</button>
        </div>
      </header>
      {error && <p className="student-alert student-alert-error" role="alert">{translateMessage(error)}</p>}
      {notice && <p className="student-alert student-alert-success" role="status">{translateMessage(notice)}</p>}

      {activeMemberships.length === 0 ? (
        <section className="student-card">
          <h2>{t("No active institution")}</h2>
          <p>{t("Attendance is available after your institution is approved and your membership is active.")}</p>
        </section>
      ) : (
        <>
          <section className="student-toolbar student-card">
            <label>
              {t("Institution")}{" "}<select
                onChange={(event) => {
                  setInstitutionId(event.target.value);
                  setStructure({ sessions: [], classes: [] });
                  setReport(null);
                }}
                value={institutionId}
              >
                {activeMemberships.map((item) => (
                  <option key={item.institution.id} value={item.institution.id}>{item.institution.name}</option>
                ))}
              </select>
            </label>
            <p>{t("Role:")}{" "}<strong>{membership?.roles.join(", ") || "member"}</strong></p>
          </section>

          {!canManage ? (
            <section className="student-card">
              <h2>{t("Attendance access unavailable")}</h2>
              <p>{t("This page provides institution-wide attendance entry and reports for institution administrators and teachers.")}</p>
            </section>
          ) : (
            <>
              <section className="student-card attendance-controls">
                <div className="attendance-scope" role="group" aria-label={t("Attendance type")}>
                  <button
                    className={scope === "student" ? "" : "button-secondary"}
                    onClick={() => { setScope("student"); setReport(null); }}
                    type="button"
                  >
                    {t("Students")}{" "}</button>
                  <button
                    className={scope === "employee" ? "" : "button-secondary"}
                    onClick={() => { setScope("employee"); setReport(null); }}
                    type="button"
                  >
                    {t("Teachers and employees")}{" "}</button>
                </div>
                <div className="attendance-filter-grid">
                  <label>{t("Attendance date")}{" "}<input onChange={(event) => setAttendanceDate(event.target.value)} type="date" value={attendanceDate} />
                  </label>
                  {scope === "student" && (
                    <>
                      <label>{t("Academic session")}{" "}<select onChange={(event) => setSessionId(event.target.value)} value={sessionId}>
                          {structure.sessions.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                        </select>
                      </label>
                      <label>{t("Class")}{" "}<select onChange={(event) => setClassId(event.target.value)} value={classId}>
                          {structure.classes.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                        </select>
                      </label>
                      <label>{t("Section")}{" "}<select onChange={(event) => setSectionId(event.target.value)} value={sectionId}>
                          <option value="">{t("All sections")}</option>
                          {selectedClass?.sections.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                        </select>
                      </label>
                    </>
                  )}
                </div>
                {scope === "student" && (!structure.sessions.length || !structure.classes.length) && (
                  <p className="field-hint">{t("Create an academic session and class before marking student attendance.")}</p>
                )}
              </section>

              <section className="student-card">
                <div className="section-heading">
                  <div>
                    <h2>{scope === "student" ? t("Student register") : t("Employee register")}</h2>
                    <p>{scope === "student" ? studentRows.length : employeeRows.length} {t("person(s) · unmarked rows are not submitted.")}</p>
                  </div>
                  <button disabled={busy || rosterLoading} onClick={() => void saveAttendance()} type="button">
                    {busy ? t("Saving…") : t("Save attendance")}
                  </button>
                </div>
                <div className="student-table-wrap">
                  <table className="student-table attendance-table">
                    <thead>
                      <tr>
                        <th>{scope === "student" ? t("Roll") : t("Employee ID")}</th>
                        <th>{t("Name")}</th>
                        {scope === "employee" && <th>{t("Designation")}</th>}
                        <th>{t("Status")}</th>
                        <th>{t("Remarks")}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {scope === "student" ? studentRows.map((row) => (
                        <tr key={row.student_id}>
                          <td>{row.roll_number} · {row.student_number}</td>
                          <td>{row.full_name}{row.full_name_bn ? <span className="attendance-bengali"> {row.full_name_bn}</span> : null}</td>
                          <td>
                            <select
                              aria-label={`Attendance status for ${row.full_name}`}
                              onChange={(event) => setStatus(row.student_id, event.target.value as AttendanceStatus | "")}
                              value={row.status ?? ""}
                            >
                              {statusOptions(t)}
                            </select>
                          </td>
                          <td>
                            <input
                              aria-label={`Remarks for ${row.full_name}`}
                              maxLength={500}
                              onChange={(event) => setRemarks(row.student_id, event.target.value)}
                              value={row.remarks ?? ""}
                            />
                          </td>
                        </tr>
                      )) : employeeRows.map((row) => (
                        <tr key={row.employee_id}>
                          <td>{row.employee_number}</td>
                          <td>{row.full_name}{row.full_name_bn ? <span className="attendance-bengali"> {row.full_name_bn}</span> : null}</td>
                          <td>{row.designation}</td>
                          <td>
                            <select
                              aria-label={`Attendance status for ${row.full_name}`}
                              onChange={(event) => setStatus(row.employee_id, event.target.value as AttendanceStatus | "")}
                              value={row.status ?? ""}
                            >
                              {statusOptions(t)}
                            </select>
                          </td>
                          <td>
                            <input
                              aria-label={`Remarks for ${row.full_name}`}
                              maxLength={500}
                              onChange={(event) => setRemarks(row.employee_id, event.target.value)}
                              value={row.remarks ?? ""}
                            />
                          </td>
                        </tr>
                      ))}
                      {rosterLoading && <tr><td colSpan={scope === "student" ? 4 : 5}>{t("Loading attendance…")}</td></tr>}
                      {!rosterLoading && (scope === "student" ? studentRows.length === 0 : employeeRows.length === 0) && (
                        <tr><td colSpan={scope === "student" ? 4 : 5}>{t("No people found for this date and academic selection.")}</td></tr>
                      )}
                    </tbody>
                  </table>
                </div>
              </section>

              <section className="student-card">
                <div className="section-heading">
                  <div>
                    <h2>{t("Daily and monthly report")}</h2>
                    <p>{t("Reports include attendance records and a paginated list of recorded absences.")}</p>
                  </div>
                  <button className="button-secondary" onClick={() => window.print()} type="button">{t("Print report")}</button>
                  <button className="button-secondary" disabled={!report || busy} onClick={() => void downloadReport("pdf")} type="button">{t("Download PDF")}</button>
                  <button className="button-secondary" disabled={!report || busy} onClick={() => void downloadReport("xlsx")} type="button">{t("Download XLSX")}</button>
                </div>
                <div className="attendance-report-controls">
                  <label>{t("From")}<input onChange={(event) => setReportFrom(event.target.value)} type="date" value={reportFrom} /></label>
                  <label>{t("To")}<input onChange={(event) => setReportTo(event.target.value)} type="date" value={reportTo} /></label>
                  <button className="button-secondary" onClick={() => { setReportFrom(today()); setReportTo(today()); }} type="button">{t("Today")}</button>
                  <button
                    className="button-secondary"
                    onClick={() => {
                      const now = new Date();
                      setReportFrom(localDate(new Date(now.getFullYear(), now.getMonth(), 1)));
                      setReportTo(today());
                    }}
                    type="button"
                  >
                    {t("This month")}{" "}</button>
                  <button disabled={busy} onClick={() => void loadReport(1)} type="button">
                    {busy ? t("Loading…") : t("Load report")}
                  </button>
                </div>
                {report && (
                  <>
                    <div className="student-table-wrap">
                      <table className="student-table">
                        <thead><tr><th>{t("Date")}</th><th>{t("Present")}</th><th>{t("Absent")}</th><th>{t("Late")}</th></tr></thead>
                        <tbody>
                          {[...new Set(report.summary.map((item) => item.date))].map((date) => (
                            <tr key={date}>
                              <td>{date}</td>
                              <td>{formatNumber(report.summary.find((item) => item.date === date && item.status === "present")?.count ?? 0)}</td>
                              <td>{formatNumber(report.summary.find((item) => item.date === date && item.status === "absent")?.count ?? 0)}</td>
                              <td>{formatNumber(report.summary.find((item) => item.date === date && item.status === "late")?.count ?? 0)}</td>
                            </tr>
                          ))}
                          {report.summary.length === 0 && <tr><td colSpan={4}>{t("No attendance records in this range.")}</td></tr>}
                        </tbody>
                      </table>
                    </div>
                    <h3>{t("Recorded absences (")}{formatNumber(report.absent.meta.total)})</h3>
                    <div className="student-table-wrap">
                      <table className="student-table">
                        <thead>
                          <tr>
                            <th>{t("Date")}</th>
                            <th>{scope === "student" ? t("Student ID") : t("Employee ID")}</th>
                            <th>{t("Name")}</th>
                            {scope === "student" && <th>{t("Class / Section / Roll")}</th>}
                          </tr>
                        </thead>
                        <tbody>
                          {report.absent.data.map((item, index) => (
                            <tr key={`${String(item.date)}-${String(item.student_id ?? item.employee_id)}-${index}`}>
                              <td>{formatDate(String(item.date))}</td>
                              <td>{item.student_number ?? item.employee_number}</td>
                              <td>{item.full_name}</td>
                              {scope === "student" && <td>{item.class}{item.section ? ` / ${item.section}` : ""} / {item.roll_number}</td>}
                            </tr>
                          ))}
                          {report.absent.data.length === 0 && <tr><td colSpan={scope === "student" ? 4 : 3}>{t("No absences recorded.")}</td></tr>}
                        </tbody>
                      </table>
                    </div>
                    {report.absent.meta.last_page > 1 && (
                      <div className="pagination">
                        <button className="button-secondary" disabled={reportPage <= 1 || busy} onClick={() => void loadReport(reportPage - 1)} type="button">{t("Previous")}</button>
                        <span>{t("Page")}{" "}{formatNumber(reportPage)} {t("of")}{" "}{formatNumber(report.absent.meta.last_page)}</span>
                        <button className="button-secondary" disabled={reportPage >= report.absent.meta.last_page || busy} onClick={() => void loadReport(reportPage + 1)} type="button">{t("Next")}</button>
                      </div>
                    )}
                  </>
                )}
              </section>
            </>
          )}
        </>
      )}
    </main>
  );
}
