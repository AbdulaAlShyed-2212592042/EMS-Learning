"use client";

import { useCallback, useEffect, useMemo, useState } from "react";
import type { ChangeEvent, FormEvent } from "react";
import { useLocale } from "../../lib/i18n";

interface ApiEnvelope<T> {
  data: T;
  meta?: { current_page: number; last_page: number; per_page: number; total: number };
}

interface Membership {
  id: string;
  status: string;
  institution: { id: string; name: string; status: string };
  roles: string[];
}

interface CurrentUser {
  name: string;
  email: string;
  memberships: Membership[];
}

interface AcademicOption {
  id: string;
  name: string;
}

interface AcademicStructure {
  sessions: Array<AcademicOption & { status: string; starts_on: string; ends_on: string }>;
  classes: Array<AcademicOption & {
    status: string;
    sections: Array<AcademicOption & { status: string }>;
  }>;
}

interface Student {
  id: string;
  student_number: string;
  full_name: string;
  status: string;
  current_enrollment: {
    status: string;
    academic_session: AcademicOption;
    class: AcademicOption;
    section: AcademicOption | null;
    roll_number: string;
  } | null;
}

interface Page<T> extends ApiEnvelope<T[]> {
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

interface AcademicHistory {
  student: { id: string; student_number: string; full_name: string; status: string };
  enrollments: Array<{
    id: string;
    academic_session: string;
    academic_year: string;
    class: string;
    section: string | null;
    roll_number: string;
    status: string;
    started_on: string;
    ended_on: string | null;
    reason: string | null;
  }>;
  decisions: Array<{
    id: string;
    decision: string;
    academic_result: string;
    reason: string;
    effective_on: string;
    from: { session: string; class: string };
    to: { session: string; class: string; section: string | null };
    failed_subjects: Array<{ subject_name: string; assessment_name: string }>;
  }>;
  previous_schools: Array<{
    id: string;
    institution_name: string;
    class_name: string;
    academic_year: string | null;
    examination_name: string | null;
    result: string | null;
    document: { id: string; name: string; download_url: string } | null;
  }>;
  scholarships: Scholarship[];
  status_history: Array<{
    from: string | null;
    to: string;
    reason: string | null;
    changed_at: string;
  }>;
}

interface Scholarship {
  id: string;
  name: string;
  type: string;
  amount_minor: number | null;
  percentage: string | null;
  currency: string;
  academic_session: AcademicOption;
  effective_from: string;
  expires_on: string | null;
  status: string;
  reason: string;
  decision_reason: string | null;
}

interface IdCard {
  student: {
    id: string;
    student_number: string;
    full_name: string;
    full_name_bn: string | null;
    photo_url: string | null;
    phone: string | null;
    primary_contact_name: string | null;
    primary_contact_phone: string | null;
  };
  institution: {
    name: string;
    type: string;
    phone: string | null;
    address: string | null;
    logo_available: boolean;
    logo_url: string | null;
    id_card_theme: "emerald" | "blue" | "maroon";
    id_card_footer: string | null;
    id_card_layout: "landscape" | "portrait";
  };
  class: string | null;
  section: string | null;
  academic_session: string | null;
}

type Tab =
  | "history"
  | "promotion"
  | "transfer"
  | "lifecycle"
  | "previous-school"
  | "scholarship"
  | "id-card"
  | "reports";

const tabLabels: Array<{ id: Tab; label: string }> = [
  { id: "history", label: "Academic history" },
  { id: "promotion", label: "Promotion" },
  { id: "transfer", label: "Class transfer" },
  { id: "lifecycle", label: "Withdrawal / readmission" },
  { id: "previous-school", label: "Previous school" },
  { id: "scholarship", label: "Scholarships" },
  { id: "id-card", label: "Student ID card" },
  { id: "reports", label: "Reports" },
];

async function requestJson<T>(
  path: string,
  options: { method?: string; body?: unknown } = {},
  institutionId?: string,
): Promise<T> {
  const headers = new Headers({ Accept: "application/json" });
  if (institutionId) headers.set("X-Institution-ID", institutionId);
  const body = options.body;
  const isFormData = body instanceof FormData;
  if (body !== undefined && !isFormData) headers.set("Content-Type", "application/json");
  const requestBody: BodyInit | undefined = body instanceof FormData
    ? body
    : body === undefined
      ? undefined
      : JSON.stringify(body);
  const response = await fetch(`/api/ems/${path.replace(/^\/+/, "")}`, {
    method: options.method ?? "GET",
    headers,
    body: requestBody,
    cache: "no-store",
  });
  if (!response.ok) {
    let message = `Request failed with status ${response.status}.`;
    try {
      const body = await response.json() as { message?: string; errors?: Record<string, string[]> };
      message = body.message || Object.values(body.errors ?? {}).flat().join(" ") || message;
    } catch {
      throw new Error(message);
    }
    throw new Error(message);
  }
  if (response.status === 204) return undefined as T;
  return response.json() as Promise<T>;
}

function formValue(form: FormData, key: string): string {
  const value = form.get(key);
  return typeof value === "string" ? value.trim() : "";
}

function csvCell(value: unknown): string {
  const text = String(value ?? "");
  const safe = /^[\s]*[=+\-@]/.test(text) ? `'${text}` : text;
  return `"${safe.replaceAll('"', '""')}"`;
}

export default function AcademicRecordsManagement() {
  const { t, translateMessage, formatDate, formatNumber, formatMoney } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [activeTab, setActiveTab] = useState<Tab>("history");
  const [academic, setAcademic] = useState<AcademicStructure>({ sessions: [], classes: [] });
  const [students, setStudents] = useState<Student[]>([]);
  const [studentQuery, setStudentQuery] = useState("");
  const [studentPage, setStudentPage] = useState(1);
  const [studentLastPage, setStudentLastPage] = useState(1);
  const [selectedStudentId, setSelectedStudentId] = useState("");
  const [history, setHistory] = useState<AcademicHistory | null>(null);
  const [idCard, setIdCard] = useState<IdCard | null>(null);
  const [bulkSelectedIds, setBulkSelectedIds] = useState<string[]>([]);
  const [reportType, setReportType] = useState("promotions");
  const [reportQuery, setReportQuery] = useState("");
  const [reportSessionId, setReportSessionId] = useState("");
  const [reportStatus, setReportStatus] = useState("");
  const [reportPage, setReportPage] = useState<Page<Record<string, unknown>> | null>(null);
  const [reportPageNumber, setReportPageNumber] = useState(1);
  const [readmitClassId, setReadmitClassId] = useState("");
  const [transferClassId, setTransferClassId] = useState("");
  const [promotionClassId, setPromotionClassId] = useState("");
  const [bulkClassId, setBulkClassId] = useState("");

  const activeMemberships = useMemo(
    () => (user?.memberships ?? []).filter(
      (membership) => membership.status === "active" && membership.institution.status === "active",
    ),
    [user],
  );
  const membership = activeMemberships.find((item) => item.institution.id === institutionId);
  const isInstitutionAdmin = membership?.roles.includes("institution_admin") ?? false;
  const selectedStudent = students.find((student) => student.id === selectedStudentId) ?? null;
  const promotionSections =
    academic.classes.find((item) => item.id === promotionClassId)?.sections ?? [];
  const bulkSections = academic.classes.find((item) => item.id === bulkClassId)?.sections ?? [];
  const transferSections = academic.classes.find((item) => item.id === transferClassId)?.sections ?? [];
  const readmitSections = academic.classes.find((item) => item.id === readmitClassId)?.sections ?? [];

  const loadStudentPage = useCallback(async (page = 1, query = "") => {
    if (!institutionId) return;
    const params = new URLSearchParams({ page: String(page), per_page: "50" });
    if (query.trim()) params.set("q", query.trim());
    const result = await requestJson<Page<Student>>(
      `students?${params.toString()}`,
      {},
      institutionId,
    );
    setStudents(result.data);
    setStudentPage(result.meta.current_page);
    setStudentLastPage(result.meta.last_page);
    setBulkSelectedIds([]);
  }, [institutionId]);

  const loadHistory = useCallback(async (studentId: string) => {
    if (!institutionId || !studentId) {
      setHistory(null);
      return;
    }
    const result = await requestJson<ApiEnvelope<AcademicHistory>>(
      `students/${studentId}/academic-history`,
      {},
      institutionId,
    );
    setHistory(result.data);
  }, [institutionId]);

  const refreshWorkspace = useCallback(async () => {
    if (!institutionId) return;
    const [structure] = await Promise.all([
      requestJson<ApiEnvelope<AcademicStructure>>("academic-structure", {}, institutionId),
      loadStudentPage(1),
    ]);
    setAcademic(structure.data);
  }, [institutionId, loadStudentPage]);

  useEffect(() => {
    let active = true;
    void requestJson<ApiEnvelope<CurrentUser>>("auth/me")
      .then((response) => {
        if (!active) return;
        setUser(response.data);
        const eligible = response.data.memberships.filter(
          (item) => item.status === "active" && item.institution.status === "active",
        );
        const saved = window.localStorage.getItem("ems:selected-institution");
        const current = eligible.find((item) => item.institution.id === saved) ?? eligible[0];
        setInstitutionId(current?.institution.id ?? "");
      })
      .catch((requestError: unknown) => {
        if (active) setError(requestError instanceof Error ? requestError.message : "Sign-in required.");
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => { active = false; };
  }, []);

  useEffect(() => {
    if (!institutionId) return;
    window.localStorage.setItem("ems:selected-institution", institutionId);
    setError("");
    void refreshWorkspace().catch((requestError: unknown) => {
      setError(requestError instanceof Error ? requestError.message : "Could not load student records.");
    });
  }, [institutionId, refreshWorkspace]);

  useEffect(() => {
    if (!selectedStudentId || activeTab !== "history") return;
    void loadHistory(selectedStudentId).catch((requestError: unknown) => {
      setError(requestError instanceof Error ? requestError.message : "Could not load academic history.");
    });
  }, [activeTab, loadHistory, selectedStudentId]);

  useEffect(() => {
    if (activeTab !== "id-card" || !selectedStudentId || !institutionId) {
      setIdCard(null);
      return;
    }
    void requestJson<ApiEnvelope<IdCard>>(
      `students/${selectedStudentId}/id-card`,
      {},
      institutionId,
    ).then((result) => setIdCard(result.data))
      .catch((requestError: unknown) => {
        setError(requestError instanceof Error ? requestError.message : "Could not load the ID card.");
      });
  }, [activeTab, institutionId, selectedStudentId]);

  async function submitStudentSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    try {
      await loadStudentPage(1, studentQuery);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Student search failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitPromotion(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedStudent || !institutionId) return;
    const form = new FormData(event.currentTarget);
    const decision = formValue(form, "decision");
    const academicResult = formValue(form, "academic_result");
    const subjectName = formValue(form, "subject_name");
    const assessmentName = formValue(form, "assessment_name");
    const obtained = formValue(form, "marks_obtained");
    const total = formValue(form, "marks_total");
    if (academicResult === "failed" && (!subjectName || !assessmentName)) {
      setError("Record the failed subject and assessment before submitting a failed result.");
      return;
    }
    if ((obtained && !total) || (!obtained && total)
      || (obtained && total && Number(obtained) > Number(total))) {
      setError("Provide both marks values and ensure obtained marks do not exceed the total.");
      return;
    }
    if (!window.confirm(translateMessage(`Record ${decision} for ${selectedStudent.full_name}?`))) return;
    setBusy(true);
    setError("");
    setNotice("");
    try {
      const failedSubjects = academicResult === "failed"
        ? [{
            subject_name: subjectName,
            assessment_name: assessmentName,
            marks_obtained: obtained || null,
            marks_total: total || null,
          }]
        : [];
      await requestJson(`students/${selectedStudent.id}/promote`, {
        method: "POST",
        body: {
          academic_session_id: formValue(form, "academic_session_id"),
          class_id: formValue(form, "class_id"),
          section_id: formValue(form, "section_id") || null,
          roll_number: formValue(form, "roll_number"),
          decision,
          academic_result: academicResult,
          reason: formValue(form, "reason"),
          effective_on: formValue(form, "effective_on") || undefined,
          ...(academicResult === "failed" ? { failed_subjects: failedSubjects } : {}),
        },
      }, institutionId);
      setNotice("Academic decision recorded; both enrollment records remain in history.");
      await Promise.all([loadHistory(selectedStudent.id), loadStudentPage(studentPage)]);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Promotion failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitBulkPromotion(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!institutionId || bulkSelectedIds.length === 0) return;
    const form = new FormData(event.currentTarget);
    const startRoll = Number(formValue(form, "starting_roll_number"));
    const selected = students.filter((student) => bulkSelectedIds.includes(student.id));
    if (selected.some((student) => student.status !== "admitted" || !student.current_enrollment)) {
      setError("Bulk promotion only accepts admitted students with an active enrollment.");
      return;
    }
    if (!Number.isInteger(startRoll) || startRoll < 1) {
      setError("Enter a positive starting roll number.");
      return;
    }
    if (!window.confirm(translateMessage(`Promote ${selected.length} student(s) as one all-or-nothing operation?`))) return;
    setBusy(true);
    setError("");
    setNotice("");
    try {
      const items = selected.map((student, index) => ({
        student_id: student.id,
        academic_session_id: formValue(form, "academic_session_id"),
        class_id: formValue(form, "class_id"),
        section_id: formValue(form, "section_id") || null,
        roll_number: String(startRoll + index),
        decision: "promoted",
        academic_result: "passed",
        reason: formValue(form, "reason"),
      }));
      await requestJson("students/promotions/bulk", {
        method: "POST",
        body: { items },
      }, institutionId);
      setNotice(`${selected.length} student(s) promoted successfully.`);
      await refreshWorkspace();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Bulk promotion failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitTransfer(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedStudent || !institutionId) return;
    if (!window.confirm(translateMessage(`Transfer ${selectedStudent.full_name} to the selected class?`))) return;
    const form = new FormData(event.currentTarget);
    setBusy(true);
    setError("");
    setNotice("");
    try {
      await requestJson(`students/${selectedStudent.id}/transfer`, {
        method: "POST",
        body: {
          academic_session_id: formValue(form, "academic_session_id"),
          class_id: formValue(form, "class_id"),
          section_id: formValue(form, "section_id") || null,
          roll_number: formValue(form, "roll_number"),
          reason: formValue(form, "reason"),
          effective_date: formValue(form, "effective_date") || undefined,
        },
      }, institutionId);
      setNotice("Transfer completed; the former enrollment was retained.");
      await Promise.all([loadHistory(selectedStudent.id), loadStudentPage(studentPage)]);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Transfer failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitWithdrawal(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedStudent || !institutionId) return;
    if (!window.confirm(translateMessage(`Withdraw ${selectedStudent.full_name}? This will close the active enrollment.`))) return;
    const form = new FormData(event.currentTarget);
    setBusy(true);
    setError("");
    setNotice("");
    try {
      await requestJson(`students/${selectedStudent.id}/withdraw`, {
        method: "POST",
        body: {
          reason: formValue(form, "reason"),
          effective_date: formValue(form, "effective_date") || undefined,
        },
      }, institutionId);
      setNotice("Withdrawal recorded; historical records were preserved.");
      await Promise.all([loadHistory(selectedStudent.id), loadStudentPage(studentPage)]);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Withdrawal failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitReadmission(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedStudent || !institutionId) return;
    if (!window.confirm(translateMessage(`Readmit ${selectedStudent.full_name}?`))) return;
    const form = new FormData(event.currentTarget);
    setBusy(true);
    setError("");
    setNotice("");
    try {
      await requestJson(`students/${selectedStudent.id}/readmit`, {
        method: "POST",
        body: {
          academic_session_id: formValue(form, "academic_session_id"),
          class_id: formValue(form, "class_id"),
          section_id: formValue(form, "section_id") || null,
          roll_number: formValue(form, "roll_number"),
          reason: formValue(form, "reason"),
          effective_date: formValue(form, "effective_date") || undefined,
        },
      }, institutionId);
      setNotice("Readmission completed; withdrawal and enrollment history remain available.");
      await Promise.all([loadHistory(selectedStudent.id), loadStudentPage(studentPage)]);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Readmission failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitPreviousSchool(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedStudent || !institutionId) return;
    const formElement = event.currentTarget;
    const form = new FormData(formElement);
    setBusy(true);
    setError("");
    setNotice("");
    try {
      let documentId: string | undefined;
      const file = form.get("previous_document");
      if (file instanceof File && file.size > 0) {
        const upload = new FormData();
        upload.set("category", "previous_academic_record");
        upload.set("document", file);
        const result = await requestJson<ApiEnvelope<{ id: string }>>(
          `students/${selectedStudent.id}/documents`,
          { method: "POST", body: upload },
          institutionId,
        );
        documentId = result.data.id;
      }
      await requestJson(`students/${selectedStudent.id}/previous-schools`, {
        method: "POST",
        body: {
          institution_name: formValue(form, "institution_name"),
          class_name: formValue(form, "class_name"),
          academic_year: formValue(form, "academic_year") || null,
          examination_name: formValue(form, "examination_name") || null,
          result: formValue(form, "result") || null,
          notes: formValue(form, "notes") || null,
          document_id: documentId,
        },
      }, institutionId);
      formElement.reset();
      setNotice("Previous-school record saved.");
      await loadHistory(selectedStudent.id);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not save previous-school record.");
    } finally {
      setBusy(false);
    }
  }

  async function submitScholarship(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedStudent || !institutionId) return;
    const formElement = event.currentTarget;
    const form = new FormData(formElement);
    const valueType = formValue(form, "value_type");
    setBusy(true);
    setError("");
    setNotice("");
    try {
      await requestJson(`students/${selectedStudent.id}/scholarships`, {
        method: "POST",
        body: {
          academic_session_id: formValue(form, "academic_session_id"),
          name: formValue(form, "name"),
          type: formValue(form, "type"),
          amount_minor: valueType === "amount" ? Number(formValue(form, "amount_minor")) : null,
          percentage: valueType === "percentage" ? Number(formValue(form, "percentage")) : null,
          currency: "BDT",
          effective_from: formValue(form, "effective_from"),
          expires_on: formValue(form, "expires_on") || null,
          reason: formValue(form, "reason"),
        },
      }, institutionId);
      setNotice("Scholarship submitted for approval. It has not been applied to fees.");
      await loadHistory(selectedStudent.id);
      formElement.reset();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Scholarship could not be saved.");
    } finally {
      setBusy(false);
    }
  }

  async function decideScholarship(scholarship: Scholarship, decision: "approve" | "reject") {
    if (!selectedStudent || !institutionId) return;
    const action = decision === "approve" ? "approve" : "reject";
    if (!window.confirm(translateMessage(`${action === "approve" ? t("Approve") : t("Reject")} ${scholarship.name}?`))) return;
    const reason = window.prompt(t("Record the decision reason:"));
    if (reason === null || !reason.trim()) return;
    setBusy(true);
    setError("");
    try {
      await requestJson(
        `students/${selectedStudent.id}/scholarships/${scholarship.id}/${action}`,
        { method: "POST", body: { reason: reason.trim() } },
        institutionId,
      );
      setNotice(`Scholarship ${action === "approve" ? "approved" : "rejected"}.`);
      await loadHistory(selectedStudent.id);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Scholarship decision failed.");
    } finally {
      setBusy(false);
    }
  }

  function reportParameters(page: number, perPage: number): URLSearchParams {
    const params = new URLSearchParams({
      type: reportType,
      page: String(page),
      per_page: String(perPage),
    });
    if (reportQuery.trim()) params.set("q", reportQuery.trim());
    if (reportSessionId && !["withdrawals", "readmissions"].includes(reportType)) {
      params.set("academic_session_id", reportSessionId);
    }
    if (reportStatus && reportType === "scholarships") params.set("status", reportStatus);
    return params;
  }

  async function loadReport(event?: FormEvent<HTMLFormElement>, page = 1) {
    event?.preventDefault();
    if (!institutionId) return;
    setBusy(true);
    setError("");
    try {
      const result = await requestJson<Page<Record<string, unknown>>>(
        `academic-reports/student-progression?${reportParameters(page, 25).toString()}`,
        {},
        institutionId,
      );
      setReportPage(result);
      setReportPageNumber(page);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not load the report.");
    } finally {
      setBusy(false);
    }
  }

  function exportReport() {
    if (!reportPage || reportPage.data.length === 0) return;
    const columns = Object.keys(reportPage.data[0]);
    const csv = [
      columns.map(csvCell).join(","),
      ...reportPage.data.map((row) => columns.map((column) => csvCell(row[column])).join(",")),
    ].join("\r\n");
    const link = document.createElement("a");
    link.href = URL.createObjectURL(new Blob([`\uFEFF${csv}`], { type: "text/csv;charset=utf-8" }));
    link.download = `student-${reportType}-page-${reportPageNumber}.csv`;
    link.click();
    URL.revokeObjectURL(link.href);
  }

  async function exportAllFilteredReport() {
    if (!institutionId || !reportPage || reportPage.meta.total === 0) return;
    setBusy(true);
    setError("");
    setNotice("");
    try {
      const rows: Record<string, unknown>[] = [];
      const filters = reportParameters(1, 100);
      let page = 1;
      let lastPage = 1;
      do {
        const params = new URLSearchParams(filters);
        params.set("page", String(page));
        const result = await requestJson<Page<Record<string, unknown>>>(
          `academic-reports/student-progression?${params.toString()}`,
          {},
          institutionId,
        );
        rows.push(...result.data);
        lastPage = result.meta.last_page;
        page += 1;
      } while (page <= lastPage);

      if (rows.length === 0) return;
      const columns = Object.keys(rows[0]);
      const csv = [
        columns.map(csvCell).join(","),
        ...rows.map((row) => columns.map((column) => csvCell(row[column])).join(",")),
      ].join("\r\n");
      const url = URL.createObjectURL(new Blob([`\uFEFF${csv}`], { type: "text/csv;charset=utf-8" }));
      const link = document.createElement("a");
      link.href = url;
      link.download = `student-${reportType}-filtered.csv`;
      link.click();
      URL.revokeObjectURL(url);
      setNotice("Full filtered report exported.");
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not export the full report.");
    } finally {
      setBusy(false);
    }
  }

  function setTargetClass(
    event: ChangeEvent<HTMLSelectElement>,
    setter: (value: string) => void,
  ) {
    setter(event.target.value);
  }

  if (loading) {
    return <main className="student-page"><p role="status">{t("Loading academic records…")}</p></main>;
  }

  if (!user) {
    return (
      <main className="student-page">
        <section className="student-card">
          <h1>{t("Academic records")}</h1>
          <p>{t("Sign in through student management to access this institution workspace.")}</p>
          <a className="student-entry-link" href="/students">{t("Open student management")}</a>
          {error && <p className="student-alert student-alert-error" role="alert">{translateMessage(error)}</p>}
        </section>
      </main>
    );
  }

  if (activeMemberships.length === 0) {
    return (
      <main className="student-page">
        <section className="student-card">
          <h1>{t("Academic records")}</h1>
          <p>{t("This account does not have an active institution membership.")}</p>
          <a href="/students">{t("Return to student management")}</a>
        </section>
      </main>
    );
  }

  return (
    <main className="student-page academic-records-page">
      <header className="student-topbar">
        <div>
          <p className="eyebrow">{t("Education Management System")}</p>
          <h1>{t("Academic records")}</h1>
          <p>{t("Promotion, enrollment lifecycle, student history and academic reports.")}</p>
        </div>
        <div className="student-account">
          <label>
            {t("Institution")}{" "}<select
              aria-label={t("Select institution")}
              onChange={(event) => setInstitutionId(event.target.value)}
              value={institutionId}
            >
              {activeMemberships.map((item) => (
                <option key={item.institution.id} value={item.institution.id}>
                  {item.institution.name}
                </option>
              ))}
            </select>
          </label>
          <a href="/students">{t("Student management")}</a>
        </div>
      </header>

      {error && <p className="student-alert student-alert-error" role="alert">{translateMessage(error)}</p>}
      {notice && <p className="student-alert student-alert-success" role="status">{translateMessage(notice)}</p>}

      <section className="student-card">
        <div className="section-heading">
          <div>
            <h2>{t("Select a student")}</h2>
            <p>{t("Search and paginate institution-scoped student records.")}</p>
          </div>
          <span>{user.name}</span>
        </div>
        <form className="inline-form" onSubmit={submitStudentSearch}>
          <label>
            {t("Name or student ID")}{" "}<input
              onChange={(event) => setStudentQuery(event.target.value)}
              value={studentQuery}
            />
          </label>
          <button disabled={busy} type="submit">{t("Search")}</button>
        </form>
        {students.length === 0 ? (
          <p>{t("No students match this search.")}</p>
        ) : (
          <>
            <div className="student-table-wrap">
              <table className="student-table">
                <thead><tr><th>{t("Student")}</th><th>{t("Status")}</th><th>{t("Current placement")}</th><th>{t("Open")}</th></tr></thead>
                <tbody>
                  {students.map((student) => (
                    <tr key={student.id}>
                      <td>{student.full_name}<small>{student.student_number}</small></td>
                      <td>{translateMessage(student.status)}</td>
                      <td>
                        {student.current_enrollment
                          ? `${student.current_enrollment.class.name}${student.current_enrollment.section ? ` / ${student.current_enrollment.section.name}` : ""} · ${student.current_enrollment.academic_session.name}`
                          : "No active placement"}
                      </td>
                      <td>
                        <button
                          aria-pressed={selectedStudentId === student.id}
                          className="button-secondary"
                          onClick={() => {
                            setSelectedStudentId(student.id);
                            setHistory(null);
                            setIdCard(null);
                            setError("");
                          }}
                          type="button"
                        >
                          {selectedStudentId === student.id ? t("Selected") : t("Select")}
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <div className="pagination">
              <button
                className="button-secondary"
                disabled={studentPage <= 1 || busy}
                onClick={() => void loadStudentPage(studentPage - 1)}
                type="button"
              >{t("Previous")}</button>
              <span>{t("Page")}{" "}{formatNumber(studentPage)} {t("of")}{" "}{formatNumber(studentLastPage)}</span>
              <button
                className="button-secondary"
                disabled={studentPage >= studentLastPage || busy}
                onClick={() => void loadStudentPage(studentPage + 1)}
                type="button"
              >{t("Next")}</button>
            </div>
          </>
        )}
      </section>

      {selectedStudent && (
        <>
          <section className="student-card">
            <div className="section-heading">
              <div>
                <h2>{selectedStudent.full_name}</h2>
                <p>{selectedStudent.student_number} · {translateMessage(selectedStudent.status)}</p>
              </div>
              <span>{selectedStudent.current_enrollment?.class.name ?? t("No active enrollment")}</span>
            </div>
            <div aria-label={t("Academic record sections")} className="academic-tabs" role="tablist">
              {tabLabels.map((tab) => (
                <button
                  aria-selected={activeTab === tab.id}
                  className={activeTab === tab.id ? "academic-tab academic-tab-active" : "academic-tab"}
                  key={tab.id}
                  onClick={() => {
                    setActiveTab(tab.id);
                    setError("");
                    setNotice("");
                  }}
                  role="tab"
                  type="button"
                >{tab.label}</button>
              ))}
            </div>
          </section>

          {activeTab === "history" && (
            <section className="student-card">
              <h2>{t("Academic history")}</h2>
              {!history ? <p role="status">{t("Loading the selected student's history…")}</p> : (
                <>
                  <h3>{t("Enrollment history")}</h3>
                  {history.enrollments.length === 0 ? <p>{t("No enrollment history recorded.")}</p> : (
                    <div className="student-table-wrap">
                      <table className="student-table">
                        <thead><tr><th>{t("Year / session")}</th><th>{t("Class / section")}</th><th>{t("Roll")}</th><th>{t("Status")}</th><th>{t("Dates / reason")}</th></tr></thead>
                        <tbody>{history.enrollments.map((entry) => (
                          <tr key={entry.id}>
                            <td>{entry.academic_year}<small>{entry.academic_session}</small></td>
                            <td>{entry.class}{entry.section ? ` / ${entry.section}` : ""}</td>
                            <td>{entry.roll_number}</td><td>{translateMessage(entry.status)}</td>
                            <td>{formatDate(entry.started_on)} – {entry.ended_on ? formatDate(entry.ended_on) : t("Current")}<small>{entry.reason ?? ""}</small></td>
                          </tr>
                        ))}</tbody>
                      </table>
                    </div>
                  )}
                  <h3>{t("Promotion and repetition decisions")}</h3>
                  {history.decisions.length === 0 ? <p>{t("No academic decisions recorded.")}</p> : (
                    <ul className="plain-list">{history.decisions.map((decision) => (
                      <li key={decision.id}>
                        <strong>{translateMessage(decision.decision)}</strong> · {translateMessage(decision.academic_result)} · {formatDate(decision.effective_on)}
                        <p>{decision.from.class} → {decision.to.class} ({decision.to.session}) — {decision.reason}</p>
                        {decision.failed_subjects.map((subject) => (
                          <small key={`${decision.id}-${subject.subject_name}`}>
                            {t("Failed:")}{" "}{subject.subject_name} / {subject.assessment_name}
                          </small>
                        ))}
                      </li>
                    ))}</ul>
                  )}
                  <h3>{t("Previous institutions")}</h3>
                  {history.previous_schools.length === 0 ? <p>{t("No previous-school records recorded.")}</p> : (
                    <ul className="plain-list">{history.previous_schools.map((school) => (
                      <li key={school.id}>
                        <strong>{school.institution_name}</strong> · {school.class_name} · {school.academic_year ?? t("Year not recorded")}
                        {school.result && <p>{school.examination_name ?? t("Result")}: {school.result}</p>}
                        {school.document && (
                          <a href={`/api/ems/${school.document.download_url.replace(/^\/api\/v1\//, "")}?institution_id=${encodeURIComponent(institutionId)}`}>
                            {t("Download")}{" "}{school.document.name}
                          </a>
                        )}
                      </li>
                    ))}</ul>
                  )}
                  <h3>{t("Scholarships")}</h3>
                  {history.scholarships.length === 0 ? <p>{t("No scholarship records.")}</p> : (
                    <ul className="plain-list">{history.scholarships.map((award) => (
                      <li key={award.id}>
                        <strong>{award.name}</strong> · {award.type} · {translateMessage(award.status)} · {award.academic_session.name}
                        <p>{award.amount_minor !== null
                          ? `${(award.amount_minor / 100).toFixed(2)} ${award.currency}`
                          : `${award.percentage}%`}</p>
                      </li>
                    ))}</ul>
                  )}
                  <h3>{t("Status changes")}</h3>
                  <ul className="plain-list">{history.status_history.map((item, index) => (
                    <li key={`${item.changed_at}-${index}`}>
                      {translateMessage(item.from ?? "New")} → {translateMessage(item.to)} · {formatDate(item.changed_at)}
                      {item.reason ? <small>{item.reason}</small> : null}
                    </li>
                  ))}</ul>
                </>
              )}
            </section>
          )}

          {activeTab === "promotion" && isInstitutionAdmin && (
            <>
              <section className="student-card">
                <h2>{t("Individual promotion or repetition")}</h2>
                <p>{t("Eligibility is an explicit reviewed result. Until exam results are integrated, the academic decision is recorded by an authorized administrator.")}</p>
                <form className="form-grid" onSubmit={submitPromotion}>
                  <label>{t("Target academic session")}{" "}<select name="academic_session_id" required>
                      <option value="">{t("Select a session")}</option>
                      {academic.sessions.filter((item) => !["closed", "inactive"].includes(item.status)).map((item) => (
                        <option key={item.id} value={item.id}>{item.name} ({translateMessage(item.status)})</option>
                      ))}
                    </select>
                  </label>
                  <label>{t("Target class")}{" "}<select name="class_id" onChange={(event) => setTargetClass(event, setPromotionClassId)} required>
                      <option value="">{t("Select a class")}</option>
                      {academic.classes.filter((item) => item.status === "active").map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select>
                  </label>
                  <label>{t("Target section")}{" "}<select name="section_id">
                      <option value="">{t("No section")}</option>
                      {promotionSections.filter((item) => item.status === "active").map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select>
                  </label>
                  <label>{t("New roll number")}<input name="roll_number" required /></label>
                  <label>{t("Decision")}{" "}<select name="decision" required>
                      <option value="promoted">{t("Promoted")}</option>
                      <option value="repeated">{t("Repeat same class")}</option>
                    </select>
                  </label>
                  <label>{t("Academic result")}{" "}<select name="academic_result" required>
                      <option value="passed">{t("Passed")}</option>
                      <option value="failed">{t("Failed")}</option>
                      <option value="not_assessed">{t("Not assessed / manual review")}</option>
                    </select>
                  </label>
                  <label>{t("Effective date")}<input name="effective_on" type="date" /></label>
                  <label>{t("Decision reason")}<textarea name="reason" maxLength={500} required /></label>
                  <label>{t("Failed subject (required for failed result)")}<input name="subject_name" /></label>
                  <label>{t("Failed examination")}<input name="assessment_name" /></label>
                  <label>{t("Marks obtained")}<input min="0" name="marks_obtained" type="number" step="0.01" /></label>
                  <label>{t("Marks total")}<input min="0.01" name="marks_total" type="number" step="0.01" /></label>
                  <button disabled={busy} type="submit">{t("Record decision")}</button>
                </form>
              </section>
              <section className="student-card id-card-print-area">
                <h2>{t("Bulk promotion")}</h2>
                <p>{t("Select admitted students from the current search page. The API commits all promotions together or rolls all of them back.")}</p>
                <form className="form-grid" onSubmit={submitBulkPromotion}>
                  <label>{t("Target academic session")}{" "}<select name="academic_session_id" required>
                      <option value="">{t("Select a session")}</option>
                      {academic.sessions.filter((item) => !["closed", "inactive"].includes(item.status)).map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select>
                  </label>
                  <label>{t("Target class")}{" "}<select name="class_id" onChange={(event) => setTargetClass(event, setBulkClassId)} required>
                      <option value="">{t("Select a class")}</option>
                      {academic.classes.filter((item) => item.status === "active").map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select>
                  </label>
                  <label>{t("Target section")}{" "}<select name="section_id">
                      <option value="">{t("No section")}</option>
                      {bulkSections.filter((item) => item.status === "active").map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select>
                  </label>
                  <label>{t("Starting roll number")}<input min="1" name="starting_roll_number" required type="number" /></label>
                  <label>{t("Decision reason")}<textarea maxLength={500} name="reason" required /></label>
                  <button disabled={busy || bulkSelectedIds.length === 0} type="submit">
                    {t("Promote selected (")}{bulkSelectedIds.length})
                  </button>
                </form>
                <div className="student-table-wrap">
                  <table className="student-table">
                    <thead><tr><th>{t("Select")}</th><th>{t("Student")}</th><th>{t("Current class")}</th><th>{t("Eligibility")}</th></tr></thead>
                    <tbody>{students.map((student) => (
                      <tr key={student.id}>
                        <td><input
                          aria-label={`Select ${student.full_name} for bulk promotion`}
                          checked={bulkSelectedIds.includes(student.id)}
                          disabled={student.status !== "admitted" || !student.current_enrollment}
                          onChange={(event) => setBulkSelectedIds((ids) => event.target.checked
                            ? [...ids, student.id]
                            : ids.filter((id) => id !== student.id))}
                          type="checkbox"
                        /></td>
                        <td>{student.full_name}<small>{student.student_number}</small></td>
                        <td>{student.current_enrollment?.class.name ?? "—"}</td>
                        <td>{student.status === "admitted" ? t("Requires passed result review") : translateMessage(student.status)}</td>
                      </tr>
                    ))}</tbody>
                  </table>
                </div>
              </section>
            </>
          )}

          {activeTab === "transfer" && isInstitutionAdmin && (
            <section className="student-card">
              <h2>{t("Transfer class or section")}</h2>
              <p>{t("Transfer history is retained; choose a different target placement and record the reason.")}</p>
              <form className="form-grid" onSubmit={submitTransfer}>
                <label>{t("Target session")}<select name="academic_session_id" required>
                  <option value="">{t("Select a session")}</option>
                  {academic.sessions.filter((item) => !["closed", "inactive"].includes(item.status)).map((item) => (
                    <option key={item.id} value={item.id}>{item.name}</option>
                  ))}
                </select></label>
                <label>{t("Target class")}<select name="class_id" onChange={(event) => setTargetClass(event, setTransferClassId)} required>
                  <option value="">{t("Select a class")}</option>
                  {academic.classes.filter((item) => item.status === "active").map((item) => (
                    <option key={item.id} value={item.id}>{item.name}</option>
                  ))}
                </select></label>
                <label>{t("Target section")}<select name="section_id">
                  <option value="">{t("No section")}</option>
                  {transferSections.filter((item) => item.status === "active").map((item) => (
                    <option key={item.id} value={item.id}>{item.name}</option>
                  ))}
                </select></label>
                <label>{t("New roll number")}<input name="roll_number" required /></label>
                <label>{t("Effective date")}<input name="effective_date" type="date" /></label>
                <label>{t("Transfer reason")}<textarea maxLength={500} name="reason" required /></label>
                <button disabled={busy || selectedStudent.status !== "admitted"} type="submit">{t("Record transfer")}</button>
              </form>
            </section>
          )}

          {activeTab === "lifecycle" && isInstitutionAdmin && (
            <section className="student-card">
              {selectedStudent.status === "admitted" ? (
                <>
                  <h2>{t("Withdraw student")}</h2>
                  <form className="form-grid" onSubmit={submitWithdrawal}>
                    <label>{t("Effective date")}<input name="effective_date" type="date" /></label>
                    <label>{t("Withdrawal reason")}<textarea maxLength={500} name="reason" required /></label>
                    <button className="button-danger" disabled={busy} type="submit">{t("Withdraw student")}</button>
                  </form>
                </>
              ) : selectedStudent.status === "withdrawn" ? (
                <>
                  <h2>{t("Readmit student")}</h2>
                  <form className="form-grid" onSubmit={submitReadmission}>
                    <label>{t("Academic session")}<select name="academic_session_id" required>
                      <option value="">{t("Select a session")}</option>
                      {academic.sessions.filter((item) => !["closed", "inactive"].includes(item.status)).map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select></label>
                    <label>{t("Class")}<select name="class_id" onChange={(event) => setTargetClass(event, setReadmitClassId)} required>
                      <option value="">{t("Select a class")}</option>
                      {academic.classes.filter((item) => item.status === "active").map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select></label>
                    <label>{t("Section")}<select name="section_id">
                      <option value="">{t("No section")}</option>
                      {readmitSections.filter((item) => item.status === "active").map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select></label>
                    <label>{t("Roll number")}<input name="roll_number" required /></label>
                    <label>{t("Effective date")}<input name="effective_date" type="date" /></label>
                    <label>{t("Readmission reason")}<textarea maxLength={500} name="reason" required /></label>
                    <button disabled={busy} type="submit">{t("Readmit student")}</button>
                  </form>
                </>
              ) : (
                <p>{t("Lifecycle actions are available for admitted or withdrawn students. Current status:")}{" "}{translateMessage(selectedStudent.status)}.</p>
              )}
            </section>
          )}

          {activeTab === "previous-school" && isInstitutionAdmin && (
            <section className="student-card">
              <h2>{t("Record previous school")}</h2>
              <p>{t("Attach an optional private PDF, JPEG, or PNG academic record. Uploaded documents use tenant-scoped download authorization.")}</p>
              <form className="form-grid" onSubmit={submitPreviousSchool}>
                <label>{t("Previous institution")}<input maxLength={255} name="institution_name" required /></label>
                <label>{t("Previous class")}<input maxLength={120} name="class_name" required /></label>
                <label>{t("Academic year")}<input maxLength={100} name="academic_year" /></label>
                <label>{t("Examination")}<input maxLength={160} name="examination_name" /></label>
                <label>{t("Result")}<input maxLength={160} name="result" /></label>
                <label>{t("Record document")}<input accept=".pdf,.jpg,.jpeg,.png" name="previous_document" type="file" /></label>
                <label>{t("Notes")}<textarea maxLength={5000} name="notes" /></label>
                <button disabled={busy} type="submit">{t("Save previous-school record")}</button>
              </form>
              {history?.previous_schools.length ? (
                <ul className="plain-list">{history.previous_schools.map((school) => (
                  <li key={school.id}>
                    {school.institution_name} · {school.class_name} · {school.result ?? t("Result unavailable")}
                    {school.document && (
                      <a href={`/api/ems/${school.document.download_url.replace(/^\/api\/v1\//, "")}?institution_id=${encodeURIComponent(institutionId)}`}>
                        {t("Download")}{" "}{school.document.name}
                      </a>
                    )}
                  </li>
                ))}</ul>
              ) : <p>{t("No previous-school records recorded.")}</p>}
            </section>
          )}

          {activeTab === "scholarship" && isInstitutionAdmin && (
            <section className="student-card">
              <h2>{t("Scholarship and financial aid")}</h2>
              <p>{t("Approved awards are recorded for history only; this module does not alter fees.")}</p>
              <form className="form-grid" onSubmit={submitScholarship}>
                <label>{t("Scholarship name")}<input maxLength={160} name="name" required /></label>
                <label>{t("Type")}<select name="type" required>
                  <option value="merit">{t("Merit-based")}</option>
                  <option value="need_based">{t("Need-based")}</option>
                  <option value="other">{t("Other")}</option>
                </select></label>
                <label>{t("Academic session")}<select name="academic_session_id" required>
                  <option value="">{t("Select a session")}</option>
                  {academic.sessions.filter((item) => !["closed", "inactive"].includes(item.status)).map((item) => (
                    <option key={item.id} value={item.id}>{item.name}</option>
                  ))}
                </select></label>
                <label>{t("Value type")}<select name="value_type" required>
                  <option value="amount">{t("Fixed amount (poisha)")}</option>
                  <option value="percentage">{t("Percentage")}</option>
                </select></label>
                <label>{t("Amount in poisha")}<input min="1" name="amount_minor" type="number" /></label>
                <label>{t("Percentage")}<input min="0.01" max="100" name="percentage" step="0.01" type="number" /></label>
                <label>{t("Effective from")}<input name="effective_from" required type="date" /></label>
                <label>{t("Expires on")}<input name="expires_on" type="date" /></label>
                <label>{t("Reason")}<textarea maxLength={500} name="reason" required /></label>
                <button disabled={busy} type="submit">{t("Submit for approval")}</button>
              </form>
              <h3>{t("Scholarship history")}</h3>
              {!history ? <p>{t("Load academic history first to show scholarship records.")}</p> : history.scholarships.length === 0
                ? <p>{t("No scholarship records.")}</p>
                : <div className="student-table-wrap"><table className="student-table">
                  <thead><tr><th>{t("Award")}</th><th>{t("Session")}</th><th>{t("Value")}</th><th>{t("Dates")}</th><th>{t("Status")}</th><th>{t("Decision")}</th></tr></thead>
                  <tbody>{history.scholarships.map((award) => (
                    <tr key={award.id}>
                      <td>{award.name}<small>{award.type}</small></td>
                      <td>{award.academic_session.name}</td>
                      <td>{award.amount_minor !== null ? formatMoney(award.amount_minor) : `${formatNumber(Number(award.percentage ?? 0))}%`}</td>
                      <td>{formatDate(award.effective_from)} – {award.expires_on ? formatDate(award.expires_on) : t("No expiry")}</td>
                      <td>{translateMessage(award.status)}</td>
                      <td>{award.status === "pending" && (
                        <div className="student-action-row">
                          <button disabled={busy} onClick={() => void decideScholarship(award, "approve")} type="button">{t("Approve")}</button>
                          <button className="button-danger" disabled={busy} onClick={() => void decideScholarship(award, "reject")} type="button">{t("Reject")}</button>
                        </div>
                      )}</td>
                    </tr>
                  ))}</tbody>
                </table></div>}
            </section>
          )}

          {activeTab === "id-card" && isInstitutionAdmin && (
            <section className="student-card">
              <div className="section-heading">
                <div><h2>{t("Printable student ID card")}</h2><p>{t("Only essential student and contact details are included.")}</p></div>
                <button disabled={!idCard} onClick={() => window.print()} type="button">{t("Print card")}</button>
              </div>
              {idCard ? (
                <article className={`student-id-card theme-${idCard.institution.id_card_theme} layout-${idCard.institution.id_card_layout}`}>
                  <header>
                    {idCard.institution.logo_available && (
                      <img
                        alt={t("Institution logo")}
                        src={`/api/ems/institution/logo?institution_id=${encodeURIComponent(institutionId)}`}
                      />
                    )}
                    <strong>{idCard.institution.name}</strong>
                    <small>{idCard.institution.address}</small>
                  </header>
                  {idCard.student.photo_url && (
                    <img
                      className="student-photo"
                      alt={`Photo of ${idCard.student.full_name}`}
                      src={`/api/ems/${idCard.student.photo_url.replace(/^\/api\/v1\//, "")}`}
                    />
                  )}
                  <h3>{idCard.student.full_name}</h3>
                  {idCard.student.full_name_bn && <p lang="bn">{idCard.student.full_name_bn}</p>}
                  <dl>
                    <dt>{t("Student ID")}</dt><dd>{idCard.student.student_number}</dd>
                    <dt>{t("Class / section")}</dt><dd>{idCard.class ?? "—"}{idCard.section ? ` / ${idCard.section}` : ""}</dd>
                    <dt>{t("Session")}</dt><dd>{idCard.academic_session ?? "—"}</dd>
                    <dt>{t("Contact")}</dt><dd>{idCard.student.phone ?? idCard.student.primary_contact_phone ?? "—"}</dd>
                  </dl>
                  <footer>{idCard.institution.id_card_footer ?? idCard.institution.phone ?? idCard.student.primary_contact_name ?? ""}</footer>
                </article>
              ) : <p role="status">{t("Loading ID-card details…")}</p>}
            </section>
          )}

          {activeTab === "reports" && isInstitutionAdmin && (
            <section className="student-card">
              <h2>{t("Academic and lifecycle reports")}</h2>
              <form className="form-grid" onSubmit={(event) => void loadReport(event, 1)}>
                <label>{t("Report")}{" "}<select onChange={(event) => setReportType(event.target.value)} value={reportType}>
                    <option value="promotions">{t("Promotions")}</option>
                    <option value="repeated">{t("Repeated students")}</option>
                    <option value="transfers">{t("Class transfers")}</option>
                    <option value="withdrawals">{t("Withdrawals")}</option>
                    <option value="readmissions">{t("Readmissions")}</option>
                    <option value="scholarships">{t("Scholarships")}</option>
                  </select>
                </label>
                <label>{t("Student name or ID")}<input onChange={(event) => setReportQuery(event.target.value)} value={reportQuery} /></label>
                {!["withdrawals", "readmissions"].includes(reportType) && (
                  <label>{t("Academic session")}<select onChange={(event) => setReportSessionId(event.target.value)} value={reportSessionId}>
                    <option value="">{t("All sessions")}</option>
                    {academic.sessions.map((session) => <option key={session.id} value={session.id}>{session.name}</option>)}
                  </select></label>
                )}
                {reportType === "scholarships" && (
                  <label>{t("Status")}<select onChange={(event) => setReportStatus(event.target.value)} value={reportStatus}>
                    <option value="">{t("All")}</option><option value="pending">{t("Pending")}</option>
                    <option value="approved">{t("Approved")}</option><option value="rejected">{t("Rejected")}</option>
                  </select></label>
                )}
                <button disabled={busy} type="submit">{t("Run report")}</button>
              </form>
              {reportPage && (
                <>
                  {reportPage.data.length === 0 ? <p>{t("No matching report records.")}</p> : (
                    <div className="student-table-wrap">
                      <table className="student-table">
                        <thead><tr>{Object.keys(reportPage.data[0]).map((key) => <th key={key}>{key.replaceAll("_", " ")}</th>)}</tr></thead>
                        <tbody>{reportPage.data.map((row, index) => (
                          <tr key={index}>{Object.values(row).map((value, cell) => (
                            <td key={cell}>{value === null ? "—" : typeof value === "object" ? JSON.stringify(value) : String(value)}</td>
                          ))}</tr>
                        ))}</tbody>
                      </table>
                    </div>
                  )}
                  <div className="pagination">
                    <button className="button-secondary" disabled={reportPageNumber <= 1 || busy} onClick={() => void loadReport(undefined, reportPageNumber - 1)} type="button">{t("Previous")}</button>
                    <span>{t("Page")}{" "}{formatNumber(reportPage.meta.current_page)} {t("of")}{" "}{formatNumber(reportPage.meta.last_page)} · {formatNumber(reportPage.meta.total)} {t("record(s)")}</span>
                    <button className="button-secondary" disabled={reportPageNumber >= reportPage.meta.last_page || busy} onClick={() => void loadReport(undefined, reportPageNumber + 1)} type="button">{t("Next")}</button>
                    <button className="button-secondary" disabled={reportPage.data.length === 0} onClick={exportReport} type="button">{t("Export current page CSV")}</button>
                    <button className="button-secondary" disabled={busy || reportPage.meta.total === 0} onClick={() => void exportAllFilteredReport()} type="button">{t("Export all filtered results")}</button>
                  </div>
                </>
              )}
            </section>
          )}
        </>
      )}
      {!isInstitutionAdmin && selectedStudent && (
        <p className="student-alert student-alert-error" role="alert">
          {t("Administrative screens are hidden for this role. The API independently enforces all permissions.")}{" "}</p>
      )}
      {busy && <p role="status">{t("Saving or loading records…")}</p>}
    </main>
  );
}
