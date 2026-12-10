"use client";

import { FormEvent, useCallback, useEffect, useMemo, useState } from "react";
import { useLocale } from "../../lib/i18n";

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

interface InstitutionMember {
  id: string;
  status: string;
  user: { id: string; name: string; email: string };
  roles: string[];
}

interface AcademicOption {
  id: string;
  name: string;
}

interface AcademicSubjectOption extends AcademicOption {
  code: string;
  status: string;
}

interface ClassSubjectOption {
  academic_session: AcademicOption;
  class: AcademicOption;
  section: AcademicOption | null;
  subject: AcademicSubjectOption;
}

interface AcademicStructure {
  sessions: Array<AcademicOption & { status: string }>;
  classes: Array<AcademicOption & {
    status: string;
    sections: Array<AcademicOption & { status: string }>;
  }>;
  subjects: AcademicSubjectOption[];
  class_subjects: ClassSubjectOption[];
}

interface Qualification {
  id: string;
  qualification: string;
  field_of_study: string | null;
  institution_name: string | null;
  year_completed: number | null;
  result: string | null;
}

interface TeachingAssignment {
  id: string;
  academic_session: AcademicOption;
  class: AcademicOption;
  section: AcademicOption | null;
  subject_name: string;
  subject: AcademicSubjectOption | null;
  starts_on: string;
  ends_on: string | null;
}

interface LeaveApplication {
  id: string;
  employee: { id: string; employee_number: string; full_name: string } | null;
  leave_type: string;
  starts_on: string;
  ends_on: string;
  reason: string;
  status: string;
  decision_reason: string | null;
}

interface PayrollEntry {
  id: string;
  employee: { id: string; employee_number: string; name: string };
  period_month: string;
  base_salary_minor: number;
  allowances_minor: number;
  bonus_minor: number;
  deductions_minor: number;
  net_salary_minor: number;
  status: string;
}

interface Employee {
  id: string;
  employee_number: string;
  employee_type: "teacher" | "staff";
  full_name: string;
  full_name_bn: string | null;
  gender: string | null;
  date_of_birth: string | null;
  phone: string | null;
  email: string | null;
  address: string | null;
  department: string | null;
  designation: string;
  employment_type: string;
  joined_on: string;
  status: "active" | "resigned" | "terminated";
  photo_available: boolean;
  photo_url: string | null;
  qualifications?: Qualification[];
  teaching_assignments?: TeachingAssignment[];
  employment_history?: Array<{
    id: string;
    department: string | null;
    designation: string;
    employment_type: string;
    starts_on: string;
    ends_on: string | null;
    reason: string | null;
  }>;
  status_history?: Array<{
    from: string | null;
    to: string;
    effective_on: string;
    reason: string;
  }>;
  documents?: Array<{
    id: string;
    category: string;
    original_name: string;
    byte_size: number;
    download_url: string;
  }>;
  leave_applications?: LeaveApplication[];
}

interface ApiEnvelope<T> {
  data: T;
  meta?: { current_page: number; last_page: number; total: number };
}

interface ApiFailureBody {
  message?: string;
  errors?: Record<string, string[]>;
}

interface AssignmentDraft {
  session: string;
  classId: string;
  section: string;
  subject: string;
}

interface QualificationDraft {
  qualification: string;
  field_of_study: string;
  institution_name: string;
  year_completed: string;
  result: string;
}

async function requestJson<T>(
  path: string,
  options: { method?: string; body?: unknown } = {},
  institutionId?: string,
): Promise<T> {
  const headers = new Headers({ Accept: "application/json" });
  if (institutionId) headers.set("X-Institution-ID", institutionId);
  let body: BodyInit | undefined;
  if (options.body instanceof FormData) {
    body = options.body;
  } else if (options.body !== undefined) {
    headers.set("Content-Type", "application/json");
    body = JSON.stringify(options.body);
  }

  const response = await fetch(`/api/ems/${path.replace(/^\/+/, "")}`, {
    method: options.method ?? "GET",
    headers,
    body,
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
    const failure = payload as ApiFailureBody;
    const validationMessage = failure.errors
      ? Object.values(failure.errors).flat().join(" ")
      : "";
    throw new Error(
      validationMessage || failure.message || `The EMS API request failed (${response.status}).`,
    );
  }
  return payload as T;
}

function stringValue(data: FormData, key: string): string {
  return String(data.get(key) ?? "").trim();
}

function ApiError({ children }: { children: string }) {
  const { translateMessage } = useLocale();
  return <p className="student-alert student-alert-error" role="alert">{translateMessage(children)}</p>;
}

export default function EmployeeManagement() {
  const { t, translateMessage, formatDate, formatNumber } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [employees, setEmployees] = useState<Employee[]>([]);
  const [selectedEmployee, setSelectedEmployee] = useState<Employee | null>(null);
  const [academic, setAcademic] = useState<AcademicStructure>({
    sessions: [],
    classes: [],
    subjects: [],
    class_subjects: [],
  });
  const [members, setMembers] = useState<InstitutionMember[]>([]);
  const [assignmentDrafts, setAssignmentDrafts] = useState<AssignmentDraft[]>([]);
  const [qualificationDrafts, setQualificationDrafts] = useState<QualificationDraft[]>([]);
  const [registrationClassId, setRegistrationClassId] = useState("");
  const [registrationSessionId, setRegistrationSessionId] = useState("");
  const [registrationSectionId, setRegistrationSectionId] = useState("");
  const [leaveApplications, setLeaveApplications] = useState<LeaveApplication[]>([]);
  const [payrollEntries, setPayrollEntries] = useState<PayrollEntry[]>([]);
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("");
  const [typeFilter, setTypeFilter] = useState("");
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [total, setTotal] = useState(0);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  const memberships = user?.memberships ?? [];
  const activeMemberships = useMemo(
    () => memberships.filter((item) => item.status === "active" && item.institution.status === "active"),
    [memberships],
  );
  const currentMembership = activeMemberships.find((item) => item.institution.id === institutionId);
  const isInstitutionAdmin = currentMembership?.roles.includes("institution_admin") ?? false;
  const isTeacher = currentMembership?.roles.includes("teacher") ?? false;
  const registrationSubjectIds = new Set(academic.class_subjects
    .filter((assignment) => assignment.academic_session.id === registrationSessionId
      && assignment.class.id === registrationClassId
      && (assignment.section === null || assignment.section.id === registrationSectionId))
    .map((assignment) => assignment.subject.id));
  const registrationSubjects = academic.subjects.filter((subject) =>
    subject.status === "active" && registrationSubjectIds.has(subject.id));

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

  useEffect(() => { void loadUser(); }, [loadUser]);

  useEffect(() => {
    if (!activeMemberships.length) {
      setInstitutionId("");
      return;
    }
    const saved = window.localStorage.getItem("ems:selected-institution");
    const match = activeMemberships.find((item) => item.institution.id === saved);
    setInstitutionId(match?.institution.id ?? activeMemberships[0].institution.id);
  }, [activeMemberships]);

  const loadEmployees = useCallback(async () => {
    if (!institutionId || !isInstitutionAdmin) return;
    const params = new URLSearchParams({ page: String(page), per_page: "25" });
    if (search.trim()) params.set("q", search.trim());
    if (statusFilter) params.set("status", statusFilter);
    if (typeFilter) params.set("employee_type", typeFilter);
    try {
      const response = await requestJson<ApiEnvelope<Employee[]>>(
        `employees?${params.toString()}`, {}, institutionId,
      );
      setEmployees(response.data);
      setTotal(response.meta?.total ?? 0);
      setLastPage(response.meta?.last_page ?? 1);
      setError("");
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not load employees.");
    }
  }, [institutionId, isInstitutionAdmin, page, search, statusFilter, typeFilter]);

  const loadLeaves = useCallback(async () => {
    if (!institutionId || !isInstitutionAdmin) return;
    try {
      const response = await requestJson<ApiEnvelope<LeaveApplication[]>>(
        "employees/leave-applications?per_page=100", {}, institutionId,
      );
      setLeaveApplications(response.data);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not load leave applications.");
    }
  }, [institutionId, isInstitutionAdmin]);

  const loadPayroll = useCallback(async () => {
    if (!institutionId || !isInstitutionAdmin) return;
    try {
      const response = await requestJson<ApiEnvelope<PayrollEntry[]>>(
        "employees/payroll?per_page=100", {}, institutionId,
      );
      setPayrollEntries(response.data);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not load payroll.");
    }
  }, [institutionId, isInstitutionAdmin]);

  const loadAcademic = useCallback(async () => {
    if (!institutionId) return;
    try {
      const response = await requestJson<ApiEnvelope<AcademicStructure>>(
        "academic-structure", {}, institutionId,
      );
      setAcademic(response.data);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not load academic structure.");
    }
  }, [institutionId]);

  const loadMembers = useCallback(async () => {
    if (!institutionId || !isInstitutionAdmin) return;
    try {
      const response = await requestJson<ApiEnvelope<InstitutionMember[]>>(
        "institution/members?per_page=100", {}, institutionId,
      );
      setMembers(response.data.filter((member) => member.status === "active"));
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not load institution members.");
    }
  }, [institutionId, isInstitutionAdmin]);

  useEffect(() => {
    if (!institutionId) return;
    window.localStorage.setItem("ems:selected-institution", institutionId);
    void loadAcademic();
    if (isInstitutionAdmin) {
      void loadLeaves();
      void loadPayroll();
      void loadMembers();
    } else if (isTeacher) {
      void openOwnProfile();
    }
    // The institution and role determine which tenant-scoped views can be requested.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [institutionId, isInstitutionAdmin, isTeacher, loadAcademic, loadLeaves, loadPayroll, loadMembers]);

  useEffect(() => {
    if (institutionId && isInstitutionAdmin) void loadEmployees();
  }, [institutionId, isInstitutionAdmin, loadEmployees]);

  async function openOwnProfile() {
    if (!institutionId) return;
    try {
      const response = await requestJson<ApiEnvelope<Employee>>("employees/me", {}, institutionId);
      setSelectedEmployee(response.data);
      setLeaveApplications(response.data.leave_applications ?? []);
      setAssignmentDrafts([]);
      setQualificationDrafts((response.data.qualifications ?? []).map((item) => ({
        qualification: item.qualification,
        field_of_study: item.field_of_study ?? "",
        institution_name: item.institution_name ?? "",
        year_completed: item.year_completed?.toString() ?? "",
        result: item.result ?? "",
      })));
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not load your employee profile.");
    }
  }

  async function openEmployee(employeeId: string) {
    if (!institutionId) return;
    setError("");
    try {
      const response = await requestJson<ApiEnvelope<Employee>>(
        `employees/${encodeURIComponent(employeeId)}`, {}, institutionId,
      );
      setSelectedEmployee(response.data);
      setQualificationDrafts((response.data.qualifications ?? []).map((item) => ({
        qualification: item.qualification,
        field_of_study: item.field_of_study ?? "",
        institution_name: item.institution_name ?? "",
        year_completed: item.year_completed?.toString() ?? "",
        result: item.result ?? "",
      })));
      setAssignmentDrafts((response.data.teaching_assignments ?? [])
        .filter((assignment) => assignment.ends_on === null)
        .map((assignment) => ({
        session: assignment.academic_session.id,
        classId: assignment.class.id,
        section: assignment.section?.id ?? "",
        subject: assignment.subject?.id ?? `legacy:${assignment.subject_name}`,
        })));
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not open employee profile.");
    }
  }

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
          email: stringValue(data, "email"),
          password: String(data.get("password") ?? ""),
          device_name: "ems-web",
        }),
      });
      if (!response.ok) {
        const failure = (await response.json()) as ApiFailureBody;
        throw new Error(failure.message ?? "Sign-in failed.");
      }
      if (!(await loadUser())) throw new Error("Sign-in succeeded, but the account profile could not be loaded.");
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
        const failure = (await response.json()) as ApiFailureBody;
        throw new Error(failure.message ?? "Logout failed.");
      }
      setUser(null);
      setSelectedEmployee(null);
      setInstitutionId("");
      window.localStorage.removeItem("ems:selected-institution");
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Logout failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitEmployee(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!institutionId) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    const session = stringValue(data, "academic_session_id");
    const classId = stringValue(data, "class_id");
    const subject = stringValue(data, "subject_public_id");
    const qualification = stringValue(data, "qualification");
    if ((session || classId || subject) && !(session && classId && subject)) {
      setError("For a teaching assignment, select an academic session, class and subject.");
      return;
    }
    const teachingAssignments = session && classId && subject
      ? [{
          academic_session_id: session,
          class_id: classId,
          section_id: stringValue(data, "section_id") || null,
          subject_public_id: subject,
        }]
      : [];
    setBusy(true);
    setError("");
    setNotice("");
    try {
      const response = await requestJson<ApiEnvelope<Employee>>("employees", {
        method: "POST",
        body: {
          employee_number: stringValue(data, "employee_number") || null,
          employee_type: stringValue(data, "employee_type"),
          full_name: stringValue(data, "full_name"),
          full_name_bn: stringValue(data, "full_name_bn") || null,
          gender: stringValue(data, "gender") || null,
          date_of_birth: stringValue(data, "date_of_birth") || null,
          phone: stringValue(data, "phone") || null,
          email: stringValue(data, "email") || null,
          address: stringValue(data, "address") || null,
          department: stringValue(data, "department") || null,
          designation: stringValue(data, "designation"),
          employment_type: stringValue(data, "employment_type"),
          joined_on: stringValue(data, "joined_on"),
          linked_user_public_id: stringValue(data, "linked_user_public_id") || null,
          qualifications: qualification ? [{
            qualification,
            field_of_study: stringValue(data, "field_of_study") || null,
            institution_name: stringValue(data, "qualification_institution") || null,
            year_completed: stringValue(data, "year_completed") || null,
            result: stringValue(data, "result") || null,
          }] : [],
          teaching_assignments: stringValue(data, "employee_type") === "teacher"
            ? teachingAssignments
            : [],
        },
      }, institutionId);
      const employeeId = response.data.id;
      const photo = data.get("photo");
      const document = data.get("document");
      try {
        if (photo instanceof File && photo.size) {
          const photoBody = new FormData();
          photoBody.set("photo", photo);
          await requestJson(`employees/${employeeId}/photo`, { method: "POST", body: photoBody }, institutionId);
        }
        if (document instanceof File && document.size) {
          const documentBody = new FormData();
          documentBody.set("document", document);
          documentBody.set("category", stringValue(data, "document_category"));
          await requestJson(`employees/${employeeId}/documents`, { method: "POST", body: documentBody }, institutionId);
        }
      } catch (uploadError) {
        setNotice(`Employee ${response.data.employee_number} was registered, but a file upload failed: ${uploadError instanceof Error ? uploadError.message : "retry from the profile."}`);
        await loadEmployees();
        await openEmployee(employeeId);
        return;
      }
      form.reset();
      setNotice(`${response.data.full_name} (${response.data.employee_number}) registered.`);
      await loadEmployees();
      await openEmployee(employeeId);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Employee registration failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitProfile(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedEmployee || !institutionId) return;
    const data = new FormData(event.currentTarget);
    setBusy(true);
    setError("");
    try {
      const response = await requestJson<ApiEnvelope<Employee>>(
        `employees/${selectedEmployee.id}`,
        {
          method: "PATCH",
          body: {
            full_name: stringValue(data, "full_name"),
            full_name_bn: stringValue(data, "full_name_bn") || null,
            gender: stringValue(data, "gender") || null,
            date_of_birth: stringValue(data, "date_of_birth") || null,
            phone: stringValue(data, "phone") || null,
            email: stringValue(data, "email") || null,
            address: stringValue(data, "address") || null,
            qualifications: qualificationDrafts
              .filter((item) => item.qualification.trim())
              .map((item) => ({
                qualification: item.qualification.trim(),
                field_of_study: item.field_of_study.trim() || null,
                institution_name: item.institution_name.trim() || null,
                year_completed: item.year_completed || null,
                result: item.result.trim() || null,
              })),
          },
        },
        institutionId,
      );
      setSelectedEmployee(response.data);
      setNotice("Employee profile updated.");
      await loadEmployees();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Profile update failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitAssignments(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedEmployee || !institutionId) return;
    const payload = assignmentDrafts
      .filter((draft) => draft.session && draft.classId && draft.subject.trim())
      .map((draft) => ({
        academic_session_id: draft.session,
        class_id: draft.classId,
        section_id: draft.section || null,
        ...(draft.subject.startsWith("legacy:")
          ? { subject_name: draft.subject.slice("legacy:".length) }
          : { subject_public_id: draft.subject }),
      }));
    setBusy(true);
    setError("");
    try {
      const response = await requestJson<ApiEnvelope<Employee>>(
        `employees/${selectedEmployee.id}/teaching-assignments`,
        { method: "PATCH", body: { teaching_assignments: payload } },
        institutionId,
      );
      setSelectedEmployee(response.data);
      setAssignmentDrafts((response.data.teaching_assignments ?? [])
        .filter((assignment) => assignment.ends_on === null)
        .map((assignment) => ({
        session: assignment.academic_session.id,
        classId: assignment.class.id,
        section: assignment.section?.id ?? "",
        subject: assignment.subject?.id ?? `legacy:${assignment.subject_name}`,
        })));
      setNotice("Teaching assignments saved.");
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not save assignments.");
    } finally {
      setBusy(false);
    }
  }

  async function employeeAction(
    action: "transfer" | "resign" | "terminate",
    event: FormEvent<HTMLFormElement>,
  ) {
    event.preventDefault();
    if (!selectedEmployee || !institutionId) return;
    const data = new FormData(event.currentTarget);
    const body = action === "transfer"
      ? {
          department: stringValue(data, "department") || null,
          designation: stringValue(data, "designation") || null,
          employment_type: stringValue(data, "employment_type") || null,
          effective_on: stringValue(data, "effective_on"),
          reason: stringValue(data, "reason"),
        }
      : {
          effective_on: stringValue(data, "effective_on"),
          reason: stringValue(data, "reason"),
        };
    setBusy(true);
    setError("");
    try {
      const response = await requestJson<ApiEnvelope<Employee>>(
        `employees/${selectedEmployee.id}/${action}`,
        { method: "POST", body },
        institutionId,
      );
      setSelectedEmployee(response.data);
      setNotice(`Employee ${action} recorded.`);
      await loadEmployees();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : `Employee ${action} failed.`);
    } finally {
      setBusy(false);
    }
  }

  async function uploadFile(event: FormEvent<HTMLFormElement>, type: "photo" | "document") {
    event.preventDefault();
    if (!selectedEmployee || !institutionId) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    const file = data.get(type);
    if (!(file instanceof File) || !file.size) {
      setError(`Choose a ${type} file before uploading.`);
      return;
    }
    const body = new FormData();
    body.set(type, file);
    if (type === "document") body.set("category", stringValue(data, "category"));
    setBusy(true);
    setError("");
    try {
      await requestJson(
        `employees/${selectedEmployee.id}/${type === "photo" ? "photo" : "documents"}`,
        { method: "POST", body },
        institutionId,
      );
      await openEmployee(selectedEmployee.id);
      setNotice(translateMessage(`${type === "photo" ? "Photograph" : "Document"} uploaded to private storage.`));
      form.reset();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Upload failed.");
    } finally {
      setBusy(false);
    }
  }

  async function applyLeave(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedEmployee || !institutionId) return;
    const data = new FormData(event.currentTarget);
    setBusy(true);
    setError("");
    try {
      await requestJson(
        `employees/${selectedEmployee.id}/leave-applications`,
        {
          method: "POST",
          body: {
            leave_type: stringValue(data, "leave_type"),
            starts_on: stringValue(data, "starts_on"),
            ends_on: stringValue(data, "ends_on"),
            reason: stringValue(data, "reason"),
          },
        },
        institutionId,
      );
      setNotice("Leave application submitted.");
      if (isInstitutionAdmin) await loadLeaves();
      await openEmployee(selectedEmployee.id);
      event.currentTarget.reset();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Leave application failed.");
    } finally {
      setBusy(false);
    }
  }

  async function decideLeave(leaveId: string, decision: "approve" | "reject", reason = "") {
    if (!institutionId) return;
    setBusy(true);
    setError("");
    try {
      await requestJson(
        `employees/leave-applications/${encodeURIComponent(leaveId)}/${decision}`,
        { method: "POST", body: decision === "reject" ? { reason } : {} },
        institutionId,
      );
      setNotice(`Leave application ${decision === "approve" ? "approved" : "rejected"}.`);
      await loadLeaves();
      if (selectedEmployee) await openEmployee(selectedEmployee.id);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : `Leave ${decision} failed.`);
    } finally {
      setBusy(false);
    }
  }

  async function storeSalary(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedEmployee || !institutionId) return;
    const data = new FormData(event.currentTarget);
    setBusy(true);
    setError("");
    try {
      await requestJson(
        `employees/${selectedEmployee.id}/salary`,
        {
          method: "POST",
          body: {
            monthly_salary: Number(data.get("monthly_salary")),
            effective_from: String(data.get("effective_from")),
          },
        },
        institutionId,
      );
      setNotice("Employee salary profile saved.");
      event.currentTarget.reset();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Salary profile could not be saved.");
    } finally {
      setBusy(false);
    }
  }

  async function storePayroll(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedEmployee || !institutionId) return;
    const data = new FormData(event.currentTarget);
    setBusy(true);
    setError("");
    try {
      await requestJson(
        "employees/payroll",
        {
          method: "POST",
          body: {
            employee_public_id: selectedEmployee.id,
            period_month: String(data.get("period_month")),
            allowances_minor: Number(data.get("allowances_minor") || 0),
            bonus_minor: Number(data.get("bonus_minor") || 0),
            deductions_minor: Number(data.get("deductions_minor") || 0),
          },
        },
        institutionId,
      );
      setNotice("Payroll entry created.");
      await loadPayroll();
      event.currentTarget.reset();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Payroll entry could not be created.");
    } finally {
      setBusy(false);
    }
  }

  async function approvePayroll(entryId: string) {
    if (!institutionId) return;
    setBusy(true);
    setError("");
    try {
      await requestJson(
        `employees/payroll/${encodeURIComponent(entryId)}/approve`,
        { method: "POST", body: {} },
        institutionId,
      );
      setNotice("Payroll entry approved.");
      await loadPayroll();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Payroll approval failed.");
    } finally {
      setBusy(false);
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
          <h1>{t("Teacher and employee management")}</h1>
          <p>{t("Sign in with an institution administrator or staff account.")}</p>
        </header>
        {error && <ApiError>{translateMessage(error)}</ApiError>}
        <form className="student-card form-grid" onSubmit={(event) => void handleLogin(event)}>
          <label>{t("Email address")}<input autoComplete="username" name="email" required type="email" /></label>
          <label>{t("Password")}<input autoComplete="current-password" name="password" required type="password" /></label>
          <button disabled={busy} type="submit">{busy ? t("Signing in…") : t("Sign in")}</button>
        </form>
      </main>
    );
  }

  const pendingMemberships = memberships.filter((item) => item.institution.status === "pending");

  return (
    <main className="student-page">
      <header className="student-topbar">
        <div>
          <p className="eyebrow">{t("Education Management System")}</p>
          <h1>{t("Teacher and employee management")}</h1>
          <p>{t("Staff records, employment history, teaching assignments and leave workflows.")}</p>
        </div>
        <div className="student-account">
          <span>{user.name} · {user.email}</span>
          <button className="button-secondary" disabled={busy} onClick={() => void handleLogout()} type="button">{t("Sign out")}</button>
        </div>
      </header>
      {error && <ApiError>{translateMessage(error)}</ApiError>}
      {notice && <p className="student-alert student-alert-success" role="status">{translateMessage(notice)}</p>}

      {activeMemberships.length === 0 ? (
        <section className="student-card">
          <h2>{t("No active institution")}</h2>
          <p>{pendingMemberships.length ? t("Your institution registration is awaiting platform approval.") : t("This account has no active institution membership.")}</p>
          {pendingMemberships.map((item) => <p key={item.id}>{item.institution.name}: <strong>{translateMessage(item.institution.status)}</strong></p>)}
        </section>
      ) : (
        <>
          <section className="student-toolbar student-card">
            <label>{t("Institution")}{" "}<select
                onChange={(event) => {
                  setInstitutionId(event.target.value);
                  setSelectedEmployee(null);
                  setPage(1);
                }}
                value={institutionId}
              >
                {activeMemberships.map((item) => <option key={item.institution.id} value={item.institution.id}>{item.institution.name}</option>)}
              </select>
            </label>
            <p>{t("Role:")}{" "}<strong>{currentMembership?.roles.join(", ") || "member"}</strong></p>
          </section>

          {isInstitutionAdmin ? (
            <>
              <section className="student-card">
                <div className="section-heading">
                  <div><h2>{t("Employee register")}</h2><p>{total} {t("record(s) · select an employee number for profile and actions.")}</p></div>
                </div>
                <div className="student-filters">
                  <label>{t("Search")}<input onChange={(event) => { setSearch(event.target.value); setPage(1); }} placeholder={t("Name, employee ID, phone or department")} value={search} /></label>
                  <label>{t("Employment status")}{" "}<select onChange={(event) => { setStatusFilter(event.target.value); setPage(1); }} value={statusFilter}>
                      <option value="">{t("All statuses")}</option><option value="active">{t("Active")}</option><option value="resigned">{t("Resigned")}</option><option value="terminated">{t("Terminated")}</option>
                    </select>
                  </label>
                  <label>{t("Employee type")}{" "}<select onChange={(event) => { setTypeFilter(event.target.value); setPage(1); }} value={typeFilter}>
                      <option value="">{t("All types")}</option><option value="teacher">{t("Teacher")}</option><option value="staff">{t("Staff")}</option>
                    </select>
                  </label>
                </div>
                <div className="student-table-wrap">
                  <table className="student-table">
                    <thead><tr><th>{t("Employee ID")}</th><th>{t("Name")}</th><th>{t("Designation / department")}</th><th>{t("Type")}</th><th>{t("Status")}</th></tr></thead>
                    <tbody>
                      {employees.map((employee) => (
                        <tr key={employee.id}>
                          <td><button className="link-button" onClick={() => void openEmployee(employee.id)} type="button">{employee.employee_number}</button></td>
                          <td>{employee.full_name}</td>
                          <td>{employee.designation}{employee.department ? ` · ${employee.department}` : ""}</td>
                          <td>{employee.employee_type}</td>
                          <td><span className={`status-pill status-${employee.status}`}>{translateMessage(employee.status)}</span></td>
                        </tr>
                      ))}
                      {!employees.length && <tr><td colSpan={5}>{t("No employees match these filters.")}</td></tr>}
                    </tbody>
                  </table>
                </div>
                <div className="pagination">
                  <button className="button-secondary" disabled={page <= 1} onClick={() => setPage(page - 1)} type="button">{t("Previous")}</button>
                  <span>{t("Page")}{" "}{formatNumber(page)} {t("of")}{" "}{formatNumber(lastPage)}</span>
                  <button className="button-secondary" disabled={page >= lastPage} onClick={() => setPage(page + 1)} type="button">{t("Next")}</button>
                </div>
              </section>

              <section className="student-card">
                <h2>{t("Register employee")}</h2>
                <p>{t("Employee numbers are institution-unique. Leave the ID blank to have the API generate one.")}</p>
                <form className="form-grid" onSubmit={(event) => void submitEmployee(event)}>
                  <label>{t("Employee type")}<select name="employee_type"><option value="teacher">{t("Teacher")}</option><option value="staff">{t("Other staff")}</option></select></label>
                  <label>{t("Employee ID")}<input name="employee_number" /></label>
                  <label>{t("Full name")}<input name="full_name" required /></label>
                  <label>{t("Bengali name")}<input name="full_name_bn" /></label>
                  <label>{t("Gender")}<select name="gender"><option value="">{t("Not specified")}</option><option value="female">{t("Female")}</option><option value="male">{t("Male")}</option><option value="other">{t("Other")}</option></select></label>
                  <label>{t("Date of birth")}<input name="date_of_birth" type="date" /></label>
                  <label>{t("Phone")}<input name="phone" /></label>
                  <label>{t("Email")}<input name="email" type="email" /></label>
                  <label>{t("Department")}<input name="department" /></label>
                  <label>{t("Designation")}<input name="designation" required /></label>
                  <label>{t("Employment type")}<select name="employment_type"><option value="permanent">{t("Permanent")}</option><option value="contract">{t("Contract")}</option><option value="part_time">{t("Part time")}</option><option value="temporary">{t("Temporary")}</option></select></label>
                  <label>{t("Joining date")}<input name="joined_on" required type="date" /></label>
                  <label className="field-wide">{t("Link to institution account (optional)")}{" "}<select name="linked_user_public_id"><option value="">{t("No linked account")}</option>{members.map((member) => <option key={member.user.id} value={member.user.id}>{member.user.name} · {member.user.email}</option>)}</select>
                  </label>
                  <label className="field-wide">{t("Address")}<textarea name="address" rows={2} /></label>
                  <h3 className="field-wide">{t("Qualification (optional)")}</h3>
                  <label>{t("Qualification")}<input name="qualification" /></label>
                  <label>{t("Field of study")}<input name="field_of_study" /></label>
                  <label>{t("Qualification institution")}<input name="qualification_institution" /></label>
                  <label>{t("Year completed")}<input max={new Date().getFullYear()} min="1900" name="year_completed" type="number" /></label>
                  <label>{t("Result")}<input name="result" /></label>
                  <h3 className="field-wide">{t("Initial teaching assignment (teachers only, optional)")}</h3>
                  <label>{t("Academic session")}<select name="academic_session_id" onChange={(event) => setRegistrationSessionId(event.target.value)} value={registrationSessionId}><option value="">{t("No assignment")}</option>{academic.sessions.filter((session) => session.status === "active" || session.status === "planned").map((session) => <option key={session.id} value={session.id}>{session.name}</option>)}</select></label>
                  <label>{t("Class")}<select name="class_id" onChange={(event) => { setRegistrationClassId(event.target.value); setRegistrationSectionId(""); }} value={registrationClassId}><option value="">{t("Select class")}</option>{academic.classes.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                  <label>{t("Section")}<select name="section_id" onChange={(event) => setRegistrationSectionId(event.target.value)} value={registrationSectionId}><option value="">{t("No section")}</option>{(academic.classes.find((item) => item.id === registrationClassId)?.sections ?? []).filter((section) => section.status === "active").map((section) => <option key={section.id} value={section.id}>{section.name}</option>)}</select></label>
                  <label>{t("Offered subject")}<select name="subject_public_id"><option value="">{t("Select subject")}</option>{registrationSubjects.map((subject) => <option key={subject.id} value={subject.id}>{subject.code} · {subject.name}</option>)}</select></label>
                  <h3 className="field-wide">{t("Private files (optional)")}</h3>
                  <label>{t("Photograph")}<input accept="image/jpeg,image/png,image/webp" name="photo" type="file" /></label>
                  <label>{t("Document category")}<select name="document_category"><option value="identity">{t("Identity")}</option><option value="qualification">{t("Qualification")}</option><option value="contract">{t("Contract")}</option><option value="other">{t("Other")}</option></select></label>
                  <label className="field-wide">{t("Document (PDF/JPEG/PNG, max 10 MB)")}<input accept=".pdf,.jpg,.jpeg,.png" name="document" type="file" /></label>
                  <div className="field-wide"><button disabled={busy} type="submit">{busy ? t("Saving…") : t("Register employee")}</button></div>
                </form>
              </section>

              <section className="student-card">
                <h2>{t("Payroll")}</h2>
                {selectedEmployee ? (
                  <div className="form-grid">
                    <form className="field-wide form-grid" onSubmit={(event) => void storeSalary(event)}>
                      <h3 className="field-wide">{t("Salary profile")} — {selectedEmployee.full_name}</h3>
                      <label>{t("Monthly salary (BDT minor units)")}<input name="monthly_salary" min="0" required type="number" /></label>
                      <label>{t("Effective date")}<input defaultValue={new Date().toISOString().slice(0, 10)} name="effective_from" required type="date" /></label>
                      <button className="field-wide" disabled={busy} type="submit">{t("Save salary profile")}</button>
                    </form>
                    <form className="field-wide form-grid" onSubmit={(event) => void storePayroll(event)}>
                      <h3 className="field-wide">{t("Create payroll entry")}</h3>
                      <label>{t("Period month")}<input name="period_month" pattern="[0-9]{4}-[0-9]{2}" placeholder="2026-12" required /></label>
                      <label>{t("Allowances")}<input name="allowances_minor" min="0" type="number" defaultValue="0" /></label>
                      <label>{t("Bonus")}<input name="bonus_minor" min="0" type="number" defaultValue="0" /></label>
                      <label>{t("Deductions")}<input name="deductions_minor" min="0" type="number" defaultValue="0" /></label>
                      <button className="field-wide" disabled={busy} type="submit">{t("Create payroll entry")}</button>
                    </form>
                  </div>
                ) : <p>{t("Select an employee to manage salary and payroll.")}</p>}
                <div className="student-table-wrap">
                  <table className="student-table">
                    <thead><tr><th>{t("Employee")}</th><th>{t("Period")}</th><th>{t("Net salary")}</th><th>{t("Status")}</th><th>{t("Action")}</th></tr></thead>
                    <tbody>
                      {payrollEntries.map((entry) => (
                        <tr key={entry.id}>
                          <td>{entry.employee.name}</td>
                          <td>{entry.period_month}</td>
                          <td>{formatNumber(entry.net_salary_minor)}</td>
                          <td>{translateMessage(entry.status)}</td>
                          <td>{entry.status === "draft" ? <button disabled={busy} onClick={() => void approvePayroll(entry.id)} type="button">{t("Approve")}</button> : "—"}</td>
                        </tr>
                      ))}
                      {payrollEntries.length === 0 && <tr><td colSpan={5}>{t("No payroll entries.")}</td></tr>}
                    </tbody>
                  </table>
                </div>
              </section>

              <section className="student-card">
                <h2>{t("Leave applications")}</h2>
                <div className="student-table-wrap">
                  <table className="student-table">
                    <thead><tr><th>{t("Employee")}</th><th>{t("Type")}</th><th>{t("Dates")}</th><th>{t("Reason")}</th><th>{t("Status / action")}</th></tr></thead>
                    <tbody>
                      {leaveApplications.map((leave) => (
                        <tr key={leave.id}>
                          <td>{leave.employee?.full_name ?? t("Employee")}</td>
                          <td>{leave.leave_type}</td>
                          <td>{formatDate(leave.starts_on)} – {formatDate(leave.ends_on)}</td>
                          <td>{leave.reason}</td>
                          <td>
                            {translateMessage(leave.status)}
                            {leave.status === "pending" && (
                              <div className="student-action-row">
                                <button disabled={busy} onClick={() => void decideLeave(leave.id, "approve")} type="button">{t("Approve")}</button>
                                <button className="button-danger" disabled={busy} onClick={() => {
                                  const reason = window.prompt(t("Reason for rejection"));
                                  if (reason?.trim()) void decideLeave(leave.id, "reject", reason.trim());
                                }} type="button">{t("Reject")}</button>
                              </div>
                            )}
                          </td>
                        </tr>
                      ))}
                      {!leaveApplications.length && <tr><td colSpan={5}>{t("No leave applications found.")}</td></tr>}
                    </tbody>
                  </table>
                </div>
              </section>
            </>
          ) : isTeacher ? (
            <section className="student-card">
              <h2>{t("My employee profile and leave")}</h2>
              {selectedEmployee ? <p>{selectedEmployee.full_name} · {selectedEmployee.employee_number} · {selectedEmployee.designation}</p> : <p>{t("Your account is not linked to an employee profile yet.")}</p>}
              <button className="button-secondary" onClick={() => void openOwnProfile()} type="button">{t("Refresh my profile")}</button>
            </section>
          ) : (
            <section className="student-card"><h2>{t("Employee access unavailable")}</h2><p>{t("Your institution role does not currently have access to employee management.")}</p></section>
          )}

          {selectedEmployee && (
            <section className="student-card student-profile">
              <div className="section-heading">
                <div>
                  <p className="eyebrow">{isTeacher && !isInstitutionAdmin ? t("My employee profile") : t("Employee profile")}</p>
                  <h2>{selectedEmployee.full_name} <span className="student-number">· {selectedEmployee.employee_number}</span></h2>
                  <span className={`status-pill status-${selectedEmployee.status}`}>{translateMessage(selectedEmployee.status)}</span>
                </div>
                {!isTeacher && <button className="button-secondary" onClick={() => setSelectedEmployee(null)} type="button">{t("Close profile")}</button>}
              </div>
              {selectedEmployee.photo_available && (
                <img
                  alt={`Photograph of ${selectedEmployee.full_name}`}
                  className="student-photo"
                  src={`/api/ems/employees/${encodeURIComponent(selectedEmployee.id)}/photo?institution_id=${encodeURIComponent(institutionId)}`}
                />
              )}
              {isInstitutionAdmin && (
                <form className="form-grid profile-form" key={selectedEmployee.id} onSubmit={(event) => void submitProfile(event)}>
                  <label>{t("Full name")}<input defaultValue={selectedEmployee.full_name} name="full_name" required /></label>
                  <label>{t("Bengali name")}<input defaultValue={selectedEmployee.full_name_bn ?? ""} name="full_name_bn" /></label>
                  <label>{t("Gender")}<select defaultValue={selectedEmployee.gender ?? ""} name="gender"><option value="">{t("Not specified")}</option><option value="female">{t("Female")}</option><option value="male">{t("Male")}</option><option value="other">{t("Other")}</option></select></label>
                  <label>{t("Date of birth")}<input defaultValue={selectedEmployee.date_of_birth ?? ""} name="date_of_birth" type="date" /></label>
                  <label>{t("Phone")}<input defaultValue={selectedEmployee.phone ?? ""} name="phone" /></label>
                  <label>{t("Email")}<input defaultValue={selectedEmployee.email ?? ""} name="email" type="email" /></label>
                  <label>{t("Department")}<input readOnly value={selectedEmployee.department ?? ""} /></label>
                  <label>{t("Designation")}<input readOnly value={selectedEmployee.designation} /></label>
                  <label>{t("Employment type")}<input readOnly value={selectedEmployee.employment_type} /></label>
                  <label className="field-wide">{t("Address")}<textarea defaultValue={selectedEmployee.address ?? ""} name="address" rows={2} /></label>
                  <div className="field-wide"><button disabled={busy} type="submit">{t("Save profile changes")}</button></div>
                </form>
              )}
              <h3>{t("Employment history")}</h3>
              <ul className="plain-list">{(selectedEmployee.employment_history ?? []).map((entry) => <li key={entry.id}>{formatDate(entry.starts_on)} – {entry.ends_on ? formatDate(entry.ends_on) : t("Current")} · {entry.designation}{entry.department ? ` · ${entry.department}` : ""} · {translateMessage(entry.employment_type)}{entry.reason ? ` · ${entry.reason}` : ""}</li>)}</ul>
              <h3>{t("Qualifications")}</h3>
              <ul className="plain-list">{(selectedEmployee.qualifications ?? []).map((item) => <li key={item.id}>{item.qualification}{item.field_of_study ? ` · ${item.field_of_study}` : ""}{item.institution_name ? ` · ${item.institution_name}` : ""}{item.year_completed ? ` · ${item.year_completed}` : ""}</li>)}</ul>
              {isInstitutionAdmin && (
                <div className="qualification-editor">
                  <h4>{t("Edit qualifications")}</h4>
                  {qualificationDrafts.map((draft, index) => (
                    <div className="assignment-row" key={`qualification-${index}`}>
                      <label>{t("Qualification")}<input value={draft.qualification} onChange={(event) => setQualificationDrafts((items) => items.map((item, row) => row === index ? { ...item, qualification: event.target.value } : item))} /></label>
                      <label>{t("Field of study")}<input value={draft.field_of_study} onChange={(event) => setQualificationDrafts((items) => items.map((item, row) => row === index ? { ...item, field_of_study: event.target.value } : item))} /></label>
                      <label>{t("Institution")}<input value={draft.institution_name} onChange={(event) => setQualificationDrafts((items) => items.map((item, row) => row === index ? { ...item, institution_name: event.target.value } : item))} /></label>
                      <label>{t("Year completed")}<input max={new Date().getFullYear()} min="1900" type="number" value={draft.year_completed} onChange={(event) => setQualificationDrafts((items) => items.map((item, row) => row === index ? { ...item, year_completed: event.target.value } : item))} /></label>
                      <label>{t("Result")}<input value={draft.result} onChange={(event) => setQualificationDrafts((items) => items.map((item, row) => row === index ? { ...item, result: event.target.value } : item))} /></label>
                      <button className="button-danger" disabled={busy} onClick={() => setQualificationDrafts((items) => items.filter((_, row) => row !== index))} type="button">{t("Remove")}</button>
                    </div>
                  ))}
                  <button className="button-secondary" onClick={() => setQualificationDrafts((items) => [...items, { qualification: "", field_of_study: "", institution_name: "", year_completed: "", result: "" }])} type="button">{t("Add qualification")}</button>
                </div>
              )}

              {selectedEmployee.employee_type === "teacher" && isInstitutionAdmin && (
                <>
                  <h3>{t("Teaching assignments")}</h3>
                  <form onSubmit={(event) => void submitAssignments(event)}>
                    {assignmentDrafts.map((draft, index) => {
                      const classRecord = academic.classes.find((item) => item.id === draft.classId);
                      const classOptions = classRecord?.sections.filter((item) => item.status === "active") ?? [];
                      const offeredSubjectIds = new Set(academic.class_subjects
                        .filter((assignment) => assignment.academic_session.id === draft.session
                          && assignment.class.id === draft.classId
                          && (assignment.section === null || assignment.section.id === draft.section))
                        .map((assignment) => assignment.subject.id));
                      const offeredSubjects = academic.subjects.filter((subject) =>
                        subject.status === "active" && offeredSubjectIds.has(subject.id));
                      return (
                        <div className="assignment-row" key={`assignment-${index}`}>
                          <label>{t("Session")}<select value={draft.session} onChange={(event) => setAssignmentDrafts((items) => items.map((item, row) => row === index ? { ...item, session: event.target.value, subject: "" } : item))}><option value="">{t("Select session")}</option>{academic.sessions.filter((item) => item.status === "active" || item.status === "planned").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                          <label>{t("Class")}<select value={draft.classId} onChange={(event) => setAssignmentDrafts((items) => items.map((item, row) => row === index ? { ...item, classId: event.target.value, section: "", subject: "" } : item))}><option value="">{t("Select class")}</option>{academic.classes.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                          <label>{t("Section")}<select value={draft.section} onChange={(event) => setAssignmentDrafts((items) => items.map((item, row) => row === index ? { ...item, section: event.target.value, subject: "" } : item))}><option value="">{t("No section")}</option>{classOptions.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                          <label>{t("Offered subject")}<select value={draft.subject} onChange={(event) => setAssignmentDrafts((items) => items.map((item, row) => row === index ? { ...item, subject: event.target.value } : item))}><option value="">{t("Select subject")}</option>{draft.subject.startsWith("legacy:") && <option value={draft.subject}>{draft.subject.slice("legacy:".length)} {t("· legacy text")}</option>}{offeredSubjects.map((subject) => <option key={subject.id} value={subject.id}>{subject.code} · {subject.name}</option>)}</select></label>
                          <button className="button-danger" disabled={busy} onClick={() => setAssignmentDrafts((items) => items.filter((_, row) => row !== index))} type="button">{t("Remove")}</button>
                        </div>
                      );
                    })}
                    <div className="student-action-row">
                      <button className="button-secondary" onClick={() => setAssignmentDrafts((items) => [...items, { session: "", classId: "", section: "", subject: "" }])} type="button">{t("Add assignment")}</button>
                      <button disabled={busy} type="submit">{t("Save teaching assignments")}</button>
                    </div>
                  </form>
                </>
              )}

              {selectedEmployee.status === "active" && isInstitutionAdmin && (
                <>
                  <h3>{t("Employment lifecycle")}</h3>
                  <form className="form-grid" onSubmit={(event) => void employeeAction("transfer", event)}>
                    <label>{t("New department")}<input name="department" /></label>
                    <label>{t("New designation")}<input name="designation" /></label>
                    <label>{t("Employment type")}<select name="employment_type"><option value="">{t("Keep current")}</option><option value="permanent">{t("Permanent")}</option><option value="contract">{t("Contract")}</option><option value="part_time">{t("Part time")}</option><option value="temporary">{t("Temporary")}</option></select></label>
                    <label>{t("Effective date")}<input defaultValue={new Date().toISOString().slice(0, 10)} name="effective_on" required type="date" /></label>
                    <label className="field-wide">{t("Transfer reason")}<input name="reason" required /></label>
                    <div className="field-wide"><button disabled={busy} type="submit">{t("Record transfer")}</button></div>
                  </form>
                  {(["resign", "terminate"] as const).map((action) => (
                    <form className="inline-form" key={action} onSubmit={(event) => void employeeAction(action, event)}>
                      <label>{action === "resign" ? t("Resignation") : t("Termination")} {t("effective date")}<input defaultValue={new Date().toISOString().slice(0, 10)} name="effective_on" required type="date" /></label>
                      <label>{t("Reason")}<input name="reason" required /></label>
                      <button className="button-danger" disabled={busy} type="submit">{action === "resign" ? t("Record resignation") : t("Terminate employment")}</button>
                    </form>
                  ))}
                </>
              )}

              {isInstitutionAdmin && (
                <>
                  <h3>{t("Private employee documents")}</h3>
                  <ul className="plain-list">{(selectedEmployee.documents ?? []).map((document) => (
                    <li key={document.id}><a href={`/api/ems/employees/${encodeURIComponent(selectedEmployee.id)}/documents/${encodeURIComponent(document.id)}/download?institution_id=${encodeURIComponent(institutionId)}`}>{document.original_name}</a> · {document.category} · {Math.ceil(document.byte_size / 1024)} {t("KB")}</li>
                  ))}{!selectedEmployee.documents?.length && <li>{t("No employee documents uploaded.")}</li>}</ul>
                  <div className="profile-uploads">
                    <form className="inline-form" onSubmit={(event) => void uploadFile(event, "photo")}>
                      <label>{t("Replace photograph")}<input accept="image/jpeg,image/png,image/webp" name="photo" required type="file" /></label>
                      <button disabled={busy} type="submit">{t("Upload photo")}</button>
                    </form>
                    <form className="inline-form" onSubmit={(event) => void uploadFile(event, "document")}>
                      <label>{t("Document category")}<select name="category"><option value="identity">{t("Identity")}</option><option value="qualification">{t("Qualification")}</option><option value="contract">{t("Contract")}</option><option value="other">{t("Other")}</option></select></label>
                      <label>{t("Document")}<input accept=".pdf,.jpg,.jpeg,.png" name="document" required type="file" /></label>
                      <button disabled={busy} type="submit">{t("Upload document")}</button>
                    </form>
                  </div>
                </>
              )}

              {selectedEmployee.status === "active" && (isInstitutionAdmin || isTeacher) && (
                <>
                  <h3>{t("Apply for leave")}</h3>
                  <form className="form-grid" onSubmit={(event) => void applyLeave(event)}>
                    <label>{t("Leave type")}<select name="leave_type"><option value="annual">{t("Annual")}</option><option value="sick">{t("Sick")}</option><option value="parental">{t("Parental")}</option><option value="unpaid">{t("Unpaid")}</option><option value="other">{t("Other")}</option></select></label>
                    <label>{t("Starts on")}<input name="starts_on" required type="date" /></label>
                    <label>{t("Ends on")}<input name="ends_on" required type="date" /></label>
                    <label className="field-wide">{t("Reason")}<textarea name="reason" required rows={2} /></label>
                    <div className="field-wide"><button disabled={busy} type="submit">{t("Submit leave application")}</button></div>
                  </form>
                  <h3>{t("Leave history")}</h3>
                  <ul className="plain-list">{(selectedEmployee.leave_applications ?? []).map((leave) => <li key={leave.id}>{translateMessage(leave.leave_type)} · {formatDate(leave.starts_on)}–{formatDate(leave.ends_on)} · {translateMessage(leave.status)}{leave.decision_reason ? ` · ${leave.decision_reason}` : ""}</li>)}</ul>
                </>
              )}
            </section>
          )}
        </>
      )}
    </main>
  );
}
