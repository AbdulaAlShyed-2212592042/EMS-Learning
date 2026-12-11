"use client";

import {
  FormEvent,
  useCallback,
  useEffect,
  useMemo,
  useState,
} from "react";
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

interface AcademicOption {
  id: string;
  name: string;
}

interface AcademicStatusOption extends AcademicOption {
  status: string;
}

interface AcademicYearOption extends AcademicOption {
  starts_on: string;
  ends_on: string;
  status: string;
}

interface AcademicClassLevelOption extends AcademicOption {
  code: string | null;
  name_bn: string | null;
  sort_order: number;
  status: string;
}

interface AcademicClassOption extends AcademicOption {
  level: string | null;
  capacity: number | null;
  status: string;
  active_enrollment_count?: number | null;
  academic_level: AcademicClassLevelOption | null;
  sections: Array<AcademicOption & { capacity: number | null; status: string }>;
}

interface AcademicDepartmentOption extends AcademicOption {
  code: string | null;
  name_bn: string | null;
  status: string;
}

interface AcademicSubjectOption extends AcademicOption {
  code: string;
  name_bn: string | null;
  subject_type: "compulsory" | "optional" | "elective";
  credit_hours: string | null;
  department: AcademicOption | null;
  status: string;
}

interface AcademicClassSubjectOption {
  id: string;
  academic_session: AcademicOption;
  class: AcademicOption;
  section: AcademicOption | null;
  subject: AcademicOption & { code: string };
  is_compulsory: boolean;
  credit_hours: string | null;
}

interface AcademicClassTeacherOption {
  id: string;
  academic_session: AcademicOption;
  class: AcademicOption;
  section: AcademicOption | null;
  teacher: { id: string; employee_number: string; full_name: string };
  starts_on: string;
}

interface AcademicStructure {
  academic_years: AcademicYearOption[];
  class_levels: AcademicClassLevelOption[];
  sessions: Array<AcademicOption & {
    status: string;
    starts_on: string;
    ends_on: string;
    academic_year: AcademicOption;
  }>;
  classes: AcademicClassOption[];
  groups: AcademicStatusOption[];
  shifts: AcademicStatusOption[];
  departments: AcademicDepartmentOption[];
  subjects: AcademicSubjectOption[];
  class_subjects: AcademicClassSubjectOption[];
  class_teacher_assignments: AcademicClassTeacherOption[];
}

const emptyAcademicStructure: AcademicStructure = {
  academic_years: [],
  class_levels: [],
  sessions: [],
  classes: [],
  groups: [],
  shifts: [],
  departments: [],
  subjects: [],
  class_subjects: [],
  class_teacher_assignments: [],
};

interface AcademicTeacherOption {
  id: string;
  employee_number: string;
  full_name: string;
}

interface EnrollmentReportRow {
  class: AcademicOption;
  section: AcademicOption | null;
  capacity: number | null;
  active_enrollment_count: number;
  pending_admission_count: number;
  available_capacity: number | null;
}

interface EnrollmentReport {
  data: EnrollmentReportRow[];
  meta: {
    active_enrollment_count: number;
    pending_admission_count: number;
    group_count: number;
  };
}

interface Enrollment {
  id: string;
  academic_session: AcademicOption;
  class: AcademicOption;
  section: AcademicOption | null;
  group: AcademicOption | null;
  shift: AcademicOption | null;
  roll_number: string;
  status: string;
  started_on: string;
  ended_on: string | null;
  change_reason: string | null;
}

interface InstitutionTransfer {
  id: string;
  status: string;
  direction: "incoming" | "outgoing";
  source_institution: string;
  destination_institution: string;
  consentor_name: string;
  consented_at: string;
  request_reason: string;
  source_approved_at: string | null;
  destination_decided_at: string | null;
  decision_reason: string | null;
  destination_student_id: string | null;
  snapshot: {
    student: {
      full_name: string;
      phone: string | null;
      email: string | null;
    };
    guardians: Array<{
      full_name: string;
      phone: string | null;
      relationship: string;
    }>;
    source_academic: {
      institution_name: string;
      class_name: string;
      academic_session: string;
      academic_year: string | null;
    };
  } | null;
}

interface Student {
  id: string;
  student_number: string;
  full_name: string;
  full_name_bn: string | null;
  gender: string;
  date_of_birth: string;
  birth_registration_number: string | null;
  phone: string | null;
  email: string | null;
  address: string | null;
  status: string;
  photo_available: boolean;
  current_enrollment: Enrollment | null;
  guardians: Array<{
    id: string;
    full_name: string;
    relationship: string;
    is_primary: boolean;
    phone: string | null;
    email: string | null;
  }>;
  enrollments?: Enrollment[];
  documents?: Array<{
    id: string;
    category: string;
    original_name: string;
    mime_type: string;
    byte_size: number;
    uploaded_at: string;
  }>;
  status_history?: Array<{
    from: string | null;
    to: string;
    reason: string | null;
    changed_at: string;
  }>;
}

interface ApiEnvelope<T> {
  data: T;
  meta?: { current_page: number; last_page: number; total: number };
}

interface ApiFailureBody {
  message?: string;
  errors?: Record<string, string[]>;
}

async function requestJson<T>(
  path: string,
  options: { method?: string; body?: unknown } = {},
  institutionId?: string,
): Promise<T> {
  const headers = new Headers({ Accept: "application/json" });
  if (institutionId) {
    headers.set("X-Institution-ID", institutionId);
  }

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
  if (text !== "") {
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

function formString(data: FormData, name: string): string {
  return String(data.get(name) ?? "");
}

function ApiError({ children }: { children: string }) {
  const { translateMessage } = useLocale();
  return (
    <p className="student-alert student-alert-error" role="alert">
      {translateMessage(children)}
    </p>
  );
}

export default function StudentManagement() {
  const { t, translateMessage, formatDate, formatNumber } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [academic, setAcademic] = useState<AcademicStructure>(emptyAcademicStructure);
  const [academicTeachers, setAcademicTeachers] = useState<AcademicTeacherOption[]>([]);
  const [students, setStudents] = useState<Student[]>([]);
  const [institutionTransfers, setInstitutionTransfers] = useState<InstitutionTransfer[]>([]);
  const [transferPage, setTransferPage] = useState(1);
  const [transferLastPage, setTransferLastPage] = useState(1);
  const [selectedStudent, setSelectedStudent] = useState<Student | null>(null);
  const [total, setTotal] = useState(0);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("");
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [importReport, setImportReport] = useState<{
    imported: number;
    errors: Array<{ row: number; errors: string[] }>;
  } | null>(null);
  const [admissionClassId, setAdmissionClassId] = useState("");
  const [transferClassId, setTransferClassId] = useState("");
  const [classSubjectClassId, setClassSubjectClassId] = useState("");
  const [classTeacherClassId, setClassTeacherClassId] = useState("");
  const [classCapacityId, setClassCapacityId] = useState("");
  const [sessionEditorId, setSessionEditorId] = useState("");
  const [yearEditorId, setYearEditorId] = useState("");
  const [classLevelEditorId, setClassLevelEditorId] = useState("");
  const [departmentEditorId, setDepartmentEditorId] = useState("");
  const [subjectEditorId, setSubjectEditorId] = useState("");
  const [academicClassSearch, setAcademicClassSearch] = useState("");
  const [academicClassStatus, setAcademicClassStatus] = useState("");
  const [academicClassResults, setAcademicClassResults] = useState<AcademicClassOption[]>([]);
  const [academicClassPage, setAcademicClassPage] = useState(1);
  const [academicClassLastPage, setAcademicClassLastPage] = useState(1);
  const [academicReport, setAcademicReport] = useState<EnrollmentReport | null>(null);

  function clearWorkspaceData() {
    setAcademic(emptyAcademicStructure);
    setAcademicTeachers([]);
    setStudents([]);
    setInstitutionTransfers([]);
    setTransferPage(1);
    setTransferLastPage(1);
    setSelectedStudent(null);
    setTotal(0);
    setPage(1);
    setLastPage(1);
    setSearch("");
    setStatusFilter("");
    setImportReport(null);
    setAcademicClassResults([]);
    setAcademicClassPage(1);
    setAcademicClassLastPage(1);
    setAcademicReport(null);
  }

  const memberships = user?.memberships ?? [];
  const activeMemberships = useMemo(
    () =>
      memberships.filter(
        (membership) =>
          membership.status === "active" && membership.institution.status === "active",
      ),
    [memberships],
  );
  const currentMembership = activeMemberships.find(
    (membership) => membership.institution.id === institutionId,
  );
  const isInstitutionAdmin =
    currentMembership?.roles.includes("institution_admin") ?? false;
  const admissionSections =
    academic.classes.find((item) => item.id === admissionClassId)?.sections ?? [];
  const transferSections =
    academic.classes.find((item) => item.id === transferClassId)?.sections ?? [];

  const loadUser = useCallback(async (): Promise<boolean> => {
    try {
      const response = await requestJson<ApiEnvelope<CurrentUser>>("auth/me");
      setUser(response.data);
      setError("");
      return true;
    } catch (requestError) {
      setUser(null);
      const message =
        requestError instanceof Error ? requestError.message : "Could not load the account.";
      if (!message.toLowerCase().includes("unauthenticated")) {
        setError(message);
      }
      return false;
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadUser();
  }, [loadUser]);

  useEffect(() => {
    if (activeMemberships.length === 0) {
      setInstitutionId("");
      return;
    }

    const saved = window.localStorage.getItem("ems:selected-institution");
    const match = activeMemberships.find(
      (membership) => membership.institution.id === saved,
    );
    setInstitutionId(match?.institution.id ?? activeMemberships[0].institution.id);
  }, [activeMemberships]);

  const loadAcademic = useCallback(async () => {
    if (!institutionId) {
      return;
    }

    try {
      const response = await requestJson<ApiEnvelope<AcademicStructure>>(
        "academic-structure",
        {},
        institutionId,
      );
      setAcademic(response.data);
    } catch (requestError) {
      setAcademic(emptyAcademicStructure);
      setError(requestError instanceof Error ? requestError.message : "Could not load classes.");
    }
  }, [institutionId]);

  const loadAcademicClasses = useCallback(async (
    requestedPage = 1,
    searchTerm = "",
    statusFilter = "",
  ) => {
    if (!institutionId) {
      return;
    }
    const params = new URLSearchParams({ page: String(requestedPage), per_page: "20" });
    if (searchTerm.trim()) {
      params.set("q", searchTerm.trim());
    }
    if (statusFilter) {
      params.set("status", statusFilter);
    }
    try {
      const response = await requestJson<ApiEnvelope<AcademicClassOption[]>>(
        `academic-classes?${params.toString()}`,
        {},
        institutionId,
      );
      setAcademicClassResults(response.data);
      setAcademicClassPage(response.meta?.current_page ?? 1);
      setAcademicClassLastPage(response.meta?.last_page ?? 1);
    } catch (requestError) {
      setAcademicClassResults([]);
      setAcademicClassPage(1);
      setAcademicClassLastPage(1);
      setError(requestError instanceof Error ? requestError.message : "Could not load academic classes.");
    }
  }, [institutionId]);

  useEffect(() => {
    if (institutionId) {
      void loadAcademicClasses(1, "", "");
    }
  }, [institutionId, loadAcademicClasses]);

  const loadAcademicTeachers = useCallback(async () => {
    if (!institutionId || !isInstitutionAdmin) {
      return;
    }
    try {
      const response = await requestJson<ApiEnvelope<Array<AcademicTeacherOption & { employee_type: string }>>>(
        "employees?employee_type=teacher&status=active&per_page=100",
        {},
        institutionId,
      );
      setAcademicTeachers(response.data);
    } catch (requestError) {
      setAcademicTeachers([]);
      setError(requestError instanceof Error ? requestError.message : "Could not load active teachers.");
    }
  }, [institutionId, isInstitutionAdmin]);

  const loadInstitutionTransfers = useCallback(async (requestedPage = 1) => {
    if (!institutionId || !isInstitutionAdmin) {
      setInstitutionTransfers([]);
      setTransferPage(1);
      setTransferLastPage(1);
      return;
    }

    try {
      const params = new URLSearchParams({ page: String(requestedPage), per_page: "25" });
      const response = await requestJson<ApiEnvelope<InstitutionTransfer[]>>(
        `student-transfers?${params.toString()}`,
        {},
        institutionId,
      );
      setInstitutionTransfers(response.data);
      setTransferPage(response.meta?.current_page ?? 1);
      setTransferLastPage(response.meta?.last_page ?? 1);
    } catch (requestError) {
      setInstitutionTransfers([]);
      setTransferPage(1);
      setTransferLastPage(1);
      setError(requestError instanceof Error ? requestError.message : "Could not load student transfers.");
    }
  }, [institutionId, isInstitutionAdmin]);

  const loadStudents = useCallback(async () => {
    if (!institutionId) {
      return;
    }

    const params = new URLSearchParams({ page: String(page), per_page: "25" });
    if (search.trim()) {
      params.set("q", search.trim());
    }
    if (statusFilter) {
      params.set("status", statusFilter);
    }

    try {
      const response = await requestJson<ApiEnvelope<Student[]>>(
        `students?${params.toString()}`,
        {},
        institutionId,
      );
      setStudents(response.data);
      setTotal(response.meta?.total ?? 0);
      setLastPage(response.meta?.last_page ?? 1);
      setError("");
    } catch (requestError) {
      setStudents([]);
      setSelectedStudent(null);
      setTotal(0);
      setLastPage(1);
      setError(requestError instanceof Error ? requestError.message : "Could not load students.");
    }
  }, [institutionId, page, search, statusFilter]);

  useEffect(() => {
    if (!institutionId) {
      return;
    }
    window.localStorage.setItem("ems:selected-institution", institutionId);
    void loadAcademic();
    const timer = window.setTimeout(() => void loadStudents(), 250);
    return () => window.clearTimeout(timer);
  }, [institutionId, loadAcademic, loadStudents]);

  useEffect(() => {
    if (institutionId && isInstitutionAdmin) {
      void loadAcademicTeachers();
    }
  }, [institutionId, isInstitutionAdmin, loadAcademicTeachers]);

  useEffect(() => {
    if (institutionId && isInstitutionAdmin) {
      void loadInstitutionTransfers();
    } else {
      setInstitutionTransfers([]);
    }
  }, [institutionId, isInstitutionAdmin, loadInstitutionTransfers]);

  async function handleLogin(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    clearWorkspaceData();
    setUser(null);
    setInstitutionId("");
    window.localStorage.removeItem("ems:selected-institution");
    setBusy(true);
    setError("");
    setNotice("");
    const data = new FormData(event.currentTarget);

    try {
      const response = await fetch("/api/auth/login", {
        method: "POST",
        headers: { Accept: "application/json", "Content-Type": "application/json" },
        body: JSON.stringify({
          email: formString(data, "email"),
          password: formString(data, "password"),
          device_name: "ems-web",
        }),
      });
      if (!response.ok) {
        const failure = (await response.json()) as ApiFailureBody;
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
        const failure = (await response.json()) as ApiFailureBody;
        throw new Error(failure.message ?? "Logout failed.");
      }
      setUser(null);
      setInstitutionId("");
      clearWorkspaceData();
      window.localStorage.removeItem("ems:selected-institution");
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Logout failed.");
    } finally {
      setBusy(false);
    }
  }

  async function openStudent(studentId: string) {
    if (!institutionId) {
      return;
    }
    setError("");
    try {
      const response = await requestJson<ApiEnvelope<Student>>(
        `students/${encodeURIComponent(studentId)}`,
        {},
        institutionId,
      );
      setSelectedStudent(response.data);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not open profile.");
    }
  }

  async function submitAdmission(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!institutionId) {
      return;
    }

    setBusy(true);
    setError("");
    setNotice("");
    const form = event.currentTarget;
    const data = new FormData(form);
    const guardianName = formString(data, "guardian_name").trim();
    if (guardianName && !formString(data, "guardian_relationship").trim()) {
      setError("Enter the guardian relationship when adding a guardian.");
      setBusy(false);
      return;
    }
    const admission = {
      student_number: formString(data, "student_number"),
      full_name: formString(data, "full_name"),
      full_name_bn: formString(data, "full_name_bn"),
      gender: formString(data, "gender"),
      date_of_birth: formString(data, "date_of_birth"),
      birth_registration_number: formString(data, "birth_registration_number"),
      phone: formString(data, "phone"),
      email: formString(data, "email"),
      address: formString(data, "address"),
      academic_session_id: formString(data, "academic_session_id"),
      class_id: formString(data, "class_id"),
      section_id: formString(data, "section_id"),
      group_id: formString(data, "group_id"),
      shift_id: formString(data, "shift_id"),
      roll_number: formString(data, "roll_number"),
      guardians: guardianName
        ? [
            {
              full_name: guardianName,
              relationship: formString(data, "guardian_relationship"),
              phone: formString(data, "guardian_phone"),
              email: formString(data, "guardian_email"),
              is_primary: true,
            },
          ]
        : [],
    };

    try {
      const response = await requestJson<ApiEnvelope<Student>>(
        "students",
        { method: "POST", body: admission },
        institutionId,
      );
      const studentId = response.data.id;
      const photo = data.get("photo");
      const document = data.get("document");
      const category = formString(data, "document_category");

      try {
        if (photo instanceof File && photo.size > 0) {
          const photoData = new FormData();
          photoData.set("photo", photo);
          await requestJson(
            `students/${studentId}/photo`,
            { method: "POST", body: photoData },
            institutionId,
          );
        }
        if (document instanceof File && document.size > 0) {
          const documentData = new FormData();
          documentData.set("document", document);
          documentData.set("category", category);
          await requestJson(
            `students/${studentId}/documents`,
            { method: "POST", body: documentData },
            institutionId,
          );
        }
      } catch (uploadError) {
        setNotice(
          `Admission ${response.data.student_number} was saved, but an upload failed: ${
            uploadError instanceof Error ? uploadError.message : "please retry from the profile."
          }`,
        );
        await loadStudents();
        await openStudent(studentId);
        return;
      }

      form.reset();
      setAdmissionClassId("");
      setNotice(
        `Admission submitted for ${response.data.full_name} (${response.data.student_number}).`,
      );
      await loadStudents();
      await openStudent(studentId);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Admission failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitProfile(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedStudent || !institutionId) {
      return;
    }
    setBusy(true);
    setError("");
    const data = new FormData(event.currentTarget);

    try {
      const response = await requestJson<ApiEnvelope<Student>>(
        `students/${selectedStudent.id}`,
        {
          method: "PATCH",
          body: {
            full_name: formString(data, "full_name"),
            full_name_bn: formString(data, "full_name_bn"),
            gender: formString(data, "gender"),
            date_of_birth: formString(data, "date_of_birth"),
            birth_registration_number: formString(data, "birth_registration_number"),
            phone: formString(data, "phone"),
            email: formString(data, "email"),
            address: formString(data, "address"),
          },
        },
        institutionId,
      );
      setSelectedStudent(response.data);
      setNotice("Student profile updated.");
      await loadStudents();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Profile update failed.");
    } finally {
      setBusy(false);
    }
  }

  async function studentAction(
    action: "approve" | "reject" | "withdraw",
    reason?: string,
  ) {
    if (!selectedStudent || !institutionId) {
      return;
    }
    setBusy(true);
    setError("");
    try {
      const response = await requestJson<ApiEnvelope<Student>>(
        `students/${selectedStudent.id}/${action}`,
        {
          method: "POST",
          body: action === "reject" || action === "withdraw" ? { reason } : {},
        },
        institutionId,
      );
      setSelectedStudent(response.data);
      setNotice(`Student ${action} completed.`);
      await loadStudents();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : `Student ${action} failed.`);
    } finally {
      setBusy(false);
    }
  }

  async function submitTransfer(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedStudent || !institutionId) {
      return;
    }
    setBusy(true);
    setError("");
    const data = new FormData(event.currentTarget);
    try {
      const response = await requestJson<ApiEnvelope<Student>>(
        `students/${selectedStudent.id}/transfer`,
        {
          method: "POST",
          body: {
            academic_session_id: formString(data, "academic_session_id"),
            class_id: formString(data, "class_id"),
            section_id: formString(data, "section_id"),
            group_id: formString(data, "group_id"),
            shift_id: formString(data, "shift_id"),
            roll_number: formString(data, "roll_number"),
            reason: formString(data, "reason"),
          },
        },
        institutionId,
      );
      setSelectedStudent(response.data);
      setNotice("Academic transfer recorded; the previous enrollment remains in history.");
      await loadStudents();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Transfer failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitCrossInstitutionTransfer(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedStudent || !institutionId) {
      return;
    }
    setBusy(true);
    setError("");
    setNotice("");
    const form = event.currentTarget;
    const data = new FormData(form);
    try {
      await requestJson(
        `students/${encodeURIComponent(selectedStudent.id)}/cross-institution-transfers`,
        {
          method: "POST",
          body: {
            destination_institution_id: formString(data, "destination_institution_id").trim(),
            consentor_name: formString(data, "consentor_name").trim(),
            consented_at: formString(data, "consented_at"),
            reason: formString(data, "reason").trim(),
          },
        },
        institutionId,
      );
      form.reset();
      setNotice("Cross-institution transfer requested. It must be approved by both institutions.");
      await loadInstitutionTransfers();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Cross-institution transfer request failed.");
    } finally {
      setBusy(false);
    }
  }

  async function approveInstitutionTransfer(transferId: string) {
    if (!institutionId) {
      return;
    }
    setBusy(true);
    setError("");
    setNotice("");
    try {
      await requestJson(
        `student-transfers/${encodeURIComponent(transferId)}/source-approve`,
        { method: "POST", body: {} },
        institutionId,
      );
      setNotice("Source institution approved the transfer. The destination can now review it.");
      await loadInstitutionTransfers();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Source approval failed.");
    } finally {
      setBusy(false);
    }
  }

  async function decideInstitutionTransfer(
    event: FormEvent<HTMLFormElement>,
    transferId: string,
    decision: "accept" | "reject",
  ) {
    event.preventDefault();
    if (!institutionId) {
      return;
    }
    setBusy(true);
    setError("");
    setNotice("");
    const data = new FormData(event.currentTarget);
    const body: Record<string, string> = {
      decision,
      reason: formString(data, "reason").trim(),
    };
    if (decision === "accept") {
      body.academic_session_id = formString(data, "academic_session_id");
      body.class_id = formString(data, "class_id");
      body.roll_number = formString(data, "roll_number").trim();
    }
    try {
      await requestJson(
        `student-transfers/${encodeURIComponent(transferId)}/destination-decision`,
        { method: "POST", body },
        institutionId,
      );
      setNotice(
        decision === "accept"
          ? "Student transfer accepted and destination admission approved."
          : "Student transfer rejected. The source student remains enrolled.",
      );
      await Promise.all([loadInstitutionTransfers(), loadStudents()]);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Destination decision failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitAcademicSetup(
    event: FormEvent<HTMLFormElement>,
    endpoint: string,
  ) {
    event.preventDefault();
    if (!institutionId) {
      return;
    }
    const form = event.currentTarget;
    setBusy(true);
    setError("");
    const data = new FormData(form);
    const body = Object.fromEntries(data.entries());
    try {
      await requestJson(`/${endpoint}`, { method: "POST", body }, institutionId);
      setNotice("Academic structure saved.");
      form.reset();
      await loadAcademic();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Academic setup failed.");
    } finally {
      setBusy(false);
    }
  }

  async function searchAcademicClasses(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    await loadAcademicClasses(1, academicClassSearch, academicClassStatus);
  }

  async function loadEnrollmentReport(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!institutionId) return;
    const data = new FormData(event.currentTarget);
    const params = new URLSearchParams();
    const yearId = formString(data, "academic_year_id");
    const sessionId = formString(data, "academic_session_id");
    if (yearId) params.set("academic_year_id", yearId);
    if (sessionId) params.set("academic_session_id", sessionId);
    setBusy(true);
    setError("");
    try {
      const suffix = params.toString() ? `?${params.toString()}` : "";
      const response = await requestJson<EnrollmentReport>(
        `academic-reports/enrollment-summary${suffix}`,
        {},
        institutionId,
      );
      setAcademicReport(response);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Could not load enrollment report.");
    } finally {
      setBusy(false);
    }
  }

  async function submitAcademicYear(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!institutionId) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    setBusy(true);
    setError("");
    try {
      await requestJson("academic-years", {
        method: "POST",
        body: {
          name: formString(data, "name"),
          starts_on: formString(data, "starts_on"),
          ends_on: formString(data, "ends_on"),
          status: formString(data, "status"),
        },
      }, institutionId);
      form.reset();
      setNotice("Academic year saved.");
      await loadAcademic();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Academic year creation failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitClassLevel(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!institutionId) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    setBusy(true);
    setError("");
    try {
      await requestJson("academic-class-levels", {
        method: "POST",
        body: {
          code: formString(data, "code") || null,
          name: formString(data, "name"),
          name_bn: formString(data, "name_bn") || null,
          sort_order: formString(data, "sort_order") || 0,
          status: formString(data, "status"),
        },
      }, institutionId);
      form.reset();
      setNotice("Class level saved.");
      await loadAcademic();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Class level creation failed.");
    } finally {
      setBusy(false);
    }
  }

  async function updateAcademicItem(
    event: FormEvent<HTMLFormElement>,
    kind: "year" | "class-level" | "class" | "section" | "group" | "shift",
  ) {
    event.preventDefault();
    if (!institutionId) return;
    const data = new FormData(event.currentTarget);
    const publicId = formString(data, "public_id");
    const status = formString(data, "status");
    const routes = {
      year: "academic-years",
      "class-level": "academic-class-levels",
      class: "academic-classes",
      section: "academic-classes",
      group: "academic-groups",
      shift: "academic-shifts",
    };
    const classId = formString(data, "class_id");
    const endpoint = kind === "section"
      ? `${routes[kind]}/${encodeURIComponent(classId)}/sections/${encodeURIComponent(publicId)}`
      : `${routes[kind]}/${encodeURIComponent(publicId)}`;
    let body: Record<string, string | number | null> = { status };
    if (kind === "year") {
      body = {
        name: formString(data, "name"),
        starts_on: formString(data, "starts_on"),
        ends_on: formString(data, "ends_on"),
        status,
      };
    } else if (kind === "class-level") {
      body = {
        code: formString(data, "code") || null,
        name: formString(data, "name"),
        name_bn: formString(data, "name_bn") || null,
        sort_order: Number(formString(data, "sort_order") || 0),
        status,
      };
    }
    setBusy(true);
    setError("");
    try {
      await requestJson(endpoint, { method: "PATCH", body }, institutionId);
      setNotice("Academic record updated.");
      await loadAcademic();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Academic record update failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitSection(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!institutionId) {
      return;
    }
    const form = event.currentTarget;
    const data = new FormData(form);
    const classId = formString(data, "class_id");
    setBusy(true);
    setError("");
    try {
      await requestJson(
        `academic-classes/${encodeURIComponent(classId)}/sections`,
        {
          method: "POST",
          body: {
            name: formString(data, "name"),
            capacity: formString(data, "capacity") || null,
          },
        },
        institutionId,
      );
      setNotice("Academic section saved.");
      form.reset();
      await loadAcademic();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Section creation failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitDepartment(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!institutionId) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    setBusy(true);
    setError("");
    try {
      await requestJson("academic-departments", {
        method: "POST",
        body: {
          code: formString(data, "code") || null,
          name: formString(data, "name"),
          name_bn: formString(data, "name_bn") || null,
          status: formString(data, "status"),
        },
      }, institutionId);
      form.reset();
      setNotice("Academic department saved.");
      await loadAcademic();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Department creation failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitSubject(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!institutionId) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    setBusy(true);
    setError("");
    try {
      await requestJson("academic-subjects", {
        method: "POST",
        body: {
          code: formString(data, "code"),
          name: formString(data, "name"),
          name_bn: formString(data, "name_bn") || null,
          subject_type: formString(data, "subject_type"),
          department_public_id: formString(data, "department_public_id") || null,
          credit_hours: formString(data, "credit_hours") || null,
          status: formString(data, "status"),
        },
      }, institutionId);
      form.reset();
      setNotice("Academic subject saved.");
      await loadAcademic();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Subject creation failed.");
    } finally {
      setBusy(false);
    }
  }

  async function updateCatalogEntry(event: FormEvent<HTMLFormElement>, kind: "department" | "subject") {
    event.preventDefault();
    if (!institutionId) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    const publicId = formString(data, "public_id");
    const endpoint = kind === "department" ? "academic-departments" : "academic-subjects";
    const body = kind === "department"
      ? {
          code: formString(data, "code") || null,
          name: formString(data, "name"),
          name_bn: formString(data, "name_bn") || null,
          status: formString(data, "status"),
        }
      : {
          code: formString(data, "code"),
          name: formString(data, "name"),
          name_bn: formString(data, "name_bn") || null,
          subject_type: formString(data, "subject_type"),
          department_public_id: formString(data, "department_public_id") || null,
          credit_hours: formString(data, "credit_hours") || null,
          status: formString(data, "status"),
        };
    setBusy(true);
    setError("");
    try {
      await requestJson(`${endpoint}/${encodeURIComponent(publicId)}`, {
        method: "PATCH",
        body,
      }, institutionId);
      setNotice(translateMessage(`${kind === "department" ? "Department" : "Subject"} updated.`));
      await loadAcademic();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : `Could not update ${kind}.`);
    } finally {
      setBusy(false);
    }
  }

  async function submitClassSubject(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!institutionId) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    const classId = formString(data, "class_id");
    const sessionId = formString(data, "academic_session_id");
    const sectionId = formString(data, "section_id");
    const subjectId = formString(data, "subject_public_id");
    const current = academic.class_subjects
      .filter((assignment) => assignment.class.id === classId
        && assignment.academic_session.id === sessionId
        && (assignment.section?.id ?? "") === sectionId)
      .map((assignment) => ({
        subject_public_id: assignment.subject.id,
        is_compulsory: assignment.is_compulsory,
        credit_hours: assignment.credit_hours,
      }));
    const isCompulsory = formString(data, "is_compulsory") === "true";
    const newAssignment = {
      subject_public_id: subjectId,
      is_compulsory: isCompulsory,
      credit_hours: formString(data, "credit_hours") || null,
    };
    const subjects = [
      ...current.filter((assignment) => assignment.subject_public_id !== subjectId),
      newAssignment,
    ];
    setBusy(true);
    setError("");
    try {
      await requestJson(`academic-classes/${encodeURIComponent(classId)}/subjects`, {
        method: "POST",
        body: {
          academic_session_id: sessionId,
          section_id: sectionId || null,
          subjects,
        },
      }, institutionId);
      form.reset();
      setNotice("Subject assigned to the class and academic session.");
      await loadAcademic();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Class subject assignment failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitClassTeacher(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!institutionId) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    const classId = formString(data, "class_id");
    setBusy(true);
    setError("");
    try {
      await requestJson(`academic-classes/${encodeURIComponent(classId)}/class-teacher`, {
        method: "POST",
        body: {
          academic_session_id: formString(data, "academic_session_id"),
          section_id: formString(data, "section_id") || null,
          employee_public_id: formString(data, "employee_public_id"),
          starts_on: formString(data, "starts_on"),
        },
      }, institutionId);
      form.reset();
      setNotice("Class teacher assigned.");
      await loadAcademic();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Class teacher assignment failed.");
    } finally {
      setBusy(false);
    }
  }

  async function updateSession(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!institutionId) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    const sessionId = formString(data, "session_id");
    setBusy(true);
    setError("");
    try {
      await requestJson(`academic-sessions/${encodeURIComponent(sessionId)}`, {
        method: "PATCH",
        body: {
          starts_on: formString(data, "starts_on"),
          ends_on: formString(data, "ends_on"),
          academic_year_id: formString(data, "academic_year_id"),
          status: formString(data, "status"),
        },
      }, institutionId);
      setNotice("Academic session updated.");
      await loadAcademic();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Session update failed.");
    } finally {
      setBusy(false);
    }
  }

  async function updateCapacity(event: FormEvent<HTMLFormElement>, kind: "class" | "section") {
    event.preventDefault();
    if (!institutionId) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    const classId = formString(data, "class_id");
    const sectionId = formString(data, "section_id");
    const url = kind === "class"
      ? `academic-classes/${encodeURIComponent(classId)}`
      : `academic-classes/${encodeURIComponent(classId)}/sections/${encodeURIComponent(sectionId)}`;
    setBusy(true);
    setError("");
    try {
      await requestJson(url, {
        method: "PATCH",
        body: {
          capacity: formString(data, "capacity") || null,
          status: formString(data, "status") || undefined,
          ...(kind === "class"
            ? { level_public_id: formString(data, "level_public_id") || null }
            : {}),
        },
      }, institutionId);
      setNotice(translateMessage(`${kind === "class" ? "Class" : "Section"} capacity updated.`));
      await loadAcademic();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Capacity update failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submitProfileUpload(
    event: FormEvent<HTMLFormElement>,
    type: "photo" | "document",
  ) {
    event.preventDefault();
    if (!selectedStudent || !institutionId) {
      return;
    }
    const form = event.currentTarget;
    const data = new FormData(form);
    const file = data.get(type);
    if (!(file instanceof File) || file.size === 0) {
      setError(`Choose a ${type} file before uploading.`);
      return;
    }
    setBusy(true);
    setError("");
    const body = new FormData();
    body.set(type, file);
    if (type === "document") {
      body.set("category", formString(data, "category"));
    }
    try {
      await requestJson(
        `students/${selectedStudent.id}/${type === "photo" ? "photo" : "documents"}`,
        { method: "POST", body },
        institutionId,
      );
      await openStudent(selectedStudent.id);
      setNotice(translateMessage(`${type === "photo" ? "Photograph" : "Document"} uploaded privately.`));
      form.reset();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Upload failed.");
    } finally {
      setBusy(false);
    }
  }

  async function downloadCsv() {
    if (!institutionId) {
      return;
    }
    const params = new URLSearchParams({ institution_id: institutionId });
    if (search.trim()) {
      params.set("q", search.trim());
    }
    if (statusFilter) {
      params.set("status", statusFilter);
    }
    try {
      const response = await fetch(`/api/ems/students/export.csv?${params}`, {
        headers: { Accept: "text/csv" },
        cache: "no-store",
      });
      if (!response.ok) {
        const failure = (await response.json()) as ApiFailureBody;
        throw new Error(failure.message ?? "Student export failed.");
      }
      const blob = await response.blob();
      const url = URL.createObjectURL(blob);
      const anchor = document.createElement("a");
      anchor.href = url;
      anchor.download = "ems-students.csv";
      anchor.click();
      URL.revokeObjectURL(url);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Student export failed.");
    }
  }

  async function downloadXlsx() {
    if (!institutionId) return;
    const params = new URLSearchParams({ institution_id: institutionId });
    if (search.trim()) params.set("q", search.trim());
    if (statusFilter) params.set("status", statusFilter);
    try {
      const response = await fetch(`/api/ems/students/export.xlsx?${params}`, {
        headers: { Accept: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" },
        cache: "no-store",
      });
      if (!response.ok) {
        const failure = (await response.json()) as ApiFailureBody;
        throw new Error(failure.message ?? "Student XLSX export failed.");
      }
      const blob = await response.blob();
      const url = URL.createObjectURL(blob);
      const anchor = document.createElement("a");
      anchor.href = url;
      anchor.download = "ems-students.xlsx";
      anchor.click();
      URL.revokeObjectURL(url);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Student XLSX export failed.");
    }
  }

  async function downloadPdf() {
    if (!institutionId) return;
    const params = new URLSearchParams({ institution_id: institutionId });
    if (search.trim()) params.set("q", search.trim());
    if (statusFilter) params.set("status", statusFilter);
    try {
      const response = await fetch(`/api/ems/students/export.pdf?${params}`, {
        headers: { Accept: "application/pdf" },
        cache: "no-store",
      });
      if (!response.ok) {
        const failure = (await response.json()) as ApiFailureBody;
        throw new Error(failure.message ?? "Student PDF export failed.");
      }
      const blob = await response.blob();
      const url = URL.createObjectURL(blob);
      const anchor = document.createElement("a");
      anchor.href = url;
      anchor.download = "ems-students.pdf";
      anchor.click();
      URL.revokeObjectURL(url);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Student PDF export failed.");
    }
  }

  async function importCsv(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!institutionId) {
      return;
    }
    const form = event.currentTarget;
    const data = new FormData(form);
    const file = data.get("file");
    if (!(file instanceof File) || file.size === 0) {
      setError("Choose a CSV file to import.");
      return;
    }
    setBusy(true);
    setError("");
    const body = new FormData();
    body.set("file", file);
    try {
      const response = await requestJson<
        ApiEnvelope<{ imported: number; errors: Array<{ row: number; errors: string[] }> }>
      >("students/import.csv", { method: "POST", body }, institutionId);
      setImportReport(response.data);
      setNotice(`${response.data.imported} student admission(s) imported.`);
      form.reset();
      await loadStudents();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Student import failed.");
    } finally {
      setBusy(false);
    }
  }

  async function importXlsx(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!institutionId) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    const file = data.get("file");
    if (!(file instanceof File) || file.size === 0) {
      setError("Choose an XLSX file to import.");
      return;
    }
    setBusy(true);
    setError("");
    const body = new FormData();
    body.set("file", file);
    try {
      const response = await requestJson<
        ApiEnvelope<{ imported: number; errors: Array<{ row: number; errors: string[] }> }>
      >("students/import.xlsx", { method: "POST", body }, institutionId);
      setImportReport(response.data);
      setNotice(`${response.data.imported} student admission(s) imported from XLSX.`);
      form.reset();
      await loadStudents();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Student XLSX import failed.");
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
          <h1>{t("Student management")}</h1>
          <p>{t("Sign in with your institution administrator account to continue.")}</p>
        </header>
        {error && <ApiError>{translateMessage(error)}</ApiError>}
        <form className="student-card form-grid" onSubmit={handleLogin}>
          <label>
            {t("Email address")}{" "}<input autoComplete="username" name="email" required type="email" />
          </label>
          <label>
            {t("Password")}{" "}<input autoComplete="current-password" name="password" required type="password" />
          </label>
          <button disabled={busy} type="submit">{busy ? t("Signing in…") : t("Sign in")}</button>
        </form>
      </main>
    );
  }

  const pendingMemberships = memberships.filter(
    (membership) => membership.institution.status === "pending",
  );

  return (
    <main className="student-page">
      <header className="student-topbar">
        <div>
          <p className="eyebrow">{t("Education Management System")}</p>
          <h1>{t("Student management")}</h1>
          <p>{t("Admissions, academic placement, student profiles and history.")}</p>
        </div>
        <div className="student-account">
          <span>{user.name} · {user.email}</span>
          <a className="button-secondary" href="/academic-records">
            {t("Academic records")}{" "}</a>
          <button className="button-secondary" disabled={busy} onClick={handleLogout} type="button">
            {t("Sign out")}{" "}</button>
        </div>
      </header>

      {error && <ApiError>{translateMessage(error)}</ApiError>}
      {notice && <p className="student-alert student-alert-success" role="status">{translateMessage(notice)}</p>}

      {activeMemberships.length === 0 ? (
        <section className="student-card">
          <h2>{t("No active institution")}</h2>
          {pendingMemberships.length > 0 ? (
            <p>
              {t("Your institution registration is awaiting platform approval. You can sign in again later to check its status.")}{" "}</p>
          ) : (
            <p>{t("This account does not currently have an active institution membership.")}</p>
          )}
          {pendingMemberships.map((membership) => (
            <p key={membership.id}>
              {membership.institution.name}: <strong>{translateMessage(membership.institution.status)}</strong>
            </p>
          ))}
        </section>
      ) : (
        <>
          <section className="student-toolbar student-card">
            <label>
              {t("Institution")}{" "}<select
                onChange={(event) => {
                  clearWorkspaceData();
                  setInstitutionId(event.target.value);
                  setAdmissionClassId("");
                  setTransferClassId("");
                }}
                value={institutionId}
              >
                {activeMemberships.map((membership) => (
                  <option key={membership.institution.id} value={membership.institution.id}>
                    {membership.institution.name}
                  </option>
                ))}
              </select>
            </label>
            <p>
              {t("Role:")}{" "}<strong>{currentMembership?.roles.join(", ") || "member"}</strong>
            </p>
          </section>

          {isInstitutionAdmin && (
            <details className="student-card academic-setup">
              <summary>{t("Academic structure setup")}</summary>
              <p>{t("Manage tenant-specific academic years, sessions, class levels, classes, sections, subjects and assignments. Year and level names remain configurable for this institution's school, college or madrasa structure.")}</p>
              <div className="setup-grid">
                <form onSubmit={(event) => void submitAcademicYear(event)}>
                  <h3>{t("Academic year")}</h3>
                  <label>{t("Name")}<input name="name" required /></label>
                  <label>{t("Starts")}<input name="starts_on" required type="date" /></label>
                  <label>{t("Ends")}<input name="ends_on" required type="date" /></label>
                  <label>{t("Status")}{" "}<select name="status"><option value="planned">{t("Planned")}</option><option value="active">{t("Active")}</option></select>
                  </label>
                  <button disabled={busy} type="submit">{t("Add academic year")}</button>
                </form>
                <form onSubmit={(event) => void submitAcademicSetup(event, "academic-sessions")}>
                  <h3>{t("Academic session")}</h3>
                  <label>{t("Academic year")}{" "}<select name="academic_year_id" required>
                      <option value="">{t("Select academic year")}</option>
                      {academic.academic_years.filter((item) => item.status !== "closed" && item.status !== "inactive").map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select>
                  </label>
                  <label>{t("Name")}<input name="name" required /></label>
                  <label>{t("Starts")}<input name="starts_on" required type="date" /></label>
                  <label>{t("Ends")}<input name="ends_on" required type="date" /></label>
                  <label>{t("Status")}{" "}<select name="status"><option value="planned">{t("Planned")}</option><option value="active">{t("Active")}</option><option value="closed">{t("Closed")}</option><option value="inactive">{t("Inactive")}</option></select>
                  </label>
                  <button disabled={busy || !academic.academic_years.some((item) => item.status !== "closed" && item.status !== "inactive")} type="submit">{t("Add session")}</button>
                </form>
                <form onSubmit={(event) => void submitClassLevel(event)}>
                  <h3>{t("Class level")}</h3>
                  <label>{t("Code (optional)")}<input name="code" /></label>
                  <label>{t("Name")}<input name="name" required /></label>
                  <label>{t("Name in Bengali")}<input name="name_bn" /></label>
                  <label>{t("Display order")}<input min="0" name="sort_order" type="number" defaultValue="0" /></label>
                  <label>{t("Status")}<select name="status"><option value="active">{t("Active")}</option><option value="inactive">{t("Inactive")}</option></select></label>
                  <button disabled={busy} type="submit">{t("Add class level")}</button>
                </form>
                <form onSubmit={(event) => void submitAcademicSetup(event, "academic-classes")}>
                  <h3>{t("Class")}</h3>
                  <label>{t("Name")}<input name="name" required /></label>
                  <label>{t("Class level")}{" "}<select name="level_public_id">
                      <option value="">{t("No level")}</option>
                      {academic.class_levels.filter((item) => item.status === "active").map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select>
                  </label>
                  <label>{t("Capacity")}<input min="1" name="capacity" type="number" /></label>
                  <button disabled={busy} type="submit">{t("Add class")}</button>
                </form>
                <form onSubmit={(event) => void submitSection(event)}>
                  <h3>{t("Section")}</h3>
                  <label>{t("Class")}{" "}<select name="class_id" required>
                      {academic.classes.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>{t("Name")}<input name="name" required /></label>
                  <label>{t("Capacity")}<input min="1" name="capacity" type="number" /></label>
                  <button disabled={busy || academic.classes.length === 0} type="submit">{t("Add section")}</button>
                </form>
                <form onSubmit={(event) => void submitAcademicSetup(event, "academic-groups")}>
                  <h3>{t("Group")}</h3>
                  <label>{t("Name")}<input name="name" required /></label>
                  <button disabled={busy} type="submit">{t("Add group")}</button>
                </form>
                <form onSubmit={(event) => void submitAcademicSetup(event, "academic-shifts")}>
                  <h3>{t("Shift")}</h3>
                  <label>{t("Name")}<input name="name" required /></label>
                  <button disabled={busy} type="submit">{t("Add shift")}</button>
                </form>
              </div>
              <div className="setup-grid">
                <form onSubmit={(event) => void submitDepartment(event)}>
                  <h3>{t("Department")}</h3>
                  <label>{t("Code")}<input name="code" /></label>
                  <label>{t("Name")}<input name="name" required /></label>
                  <label>{t("Name in Bengali")}<input name="name_bn" /></label>
                  <label>{t("Status")}<select name="status"><option value="active">{t("Active")}</option><option value="inactive">{t("Inactive")}</option></select></label>
                  <button disabled={busy} type="submit">{t("Add department")}</button>
                </form>
                <form onSubmit={(event) => void submitSubject(event)}>
                  <h3>{t("Subject")}</h3>
                  <label>{t("Code")}<input name="code" required /></label>
                  <label>{t("Name")}<input name="name" required /></label>
                  <label>{t("Name in Bengali")}<input name="name_bn" /></label>
                  <label>{t("Type")}{" "}<select name="subject_type">
                      <option value="compulsory">{t("Compulsory")}</option>
                      <option value="optional">{t("Optional")}</option>
                      <option value="elective">{t("Elective")}</option>
                    </select>
                  </label>
                  <label>{t("Department")}{" "}<select name="department_public_id">
                      <option value="">{t("No department")}</option>
                      {academic.departments.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>{t("Credit hours")}<input min="0.01" name="credit_hours" step="0.01" type="number" /></label>
                  <label>{t("Status")}<select name="status"><option value="active">{t("Active")}</option><option value="inactive">{t("Inactive")}</option></select></label>
                  <button disabled={busy} type="submit">{t("Add subject")}</button>
                </form>
                <form onSubmit={(event) => void submitClassSubject(event)}>
                  <h3>{t("Assign subject to class")}</h3>
                  <label>{t("Academic session")}{" "}<select name="academic_session_id" required>
                      {academic.sessions.filter((item) => item.status === "active" || item.status === "planned").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>{t("Class")}{" "}<select
                      name="class_id"
                      onChange={(event) => setClassSubjectClassId(event.target.value)}
                      required
                      value={classSubjectClassId}
                    >
                      <option value="">{t("Select class")}</option>
                      {academic.classes.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>{t("Section (optional)")}{" "}<select name="section_id">
                      <option value="">{t("All class sections")}</option>
                      {(academic.classes.find((item) => item.id === classSubjectClassId)?.sections ?? [])
                        .filter((item) => item.status === "active")
                        .map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>{t("Subject")}{" "}<select name="subject_public_id" required>
                      {academic.subjects.map((item) => <option key={item.id} value={item.id}>{item.code} · {item.name}</option>)}
                    </select>
                  </label>
                  <label>{t("Requirement")}{" "}<select name="is_compulsory">
                      <option value="true">{t("Compulsory")}</option>
                      <option value="false">{t("Optional / elective")}</option>
                    </select>
                  </label>
                  <label>{t("Credit hours")}<input min="0" name="credit_hours" step="0.25" type="number" /></label>
                  <button disabled={busy || !academic.sessions.length || !academic.classes.length || !academic.subjects.length} type="submit">
                    {t("Save class subject")}{" "}</button>
                </form>
                <form onSubmit={(event) => void submitClassTeacher(event)}>
                  <h3>{t("Assign class teacher")}</h3>
                  <label>{t("Academic session")}{" "}<select name="academic_session_id" required>
                      {academic.sessions.filter((item) => item.status === "active" || item.status === "planned").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>{t("Class")}{" "}<select
                      name="class_id"
                      onChange={(event) => setClassTeacherClassId(event.target.value)}
                      required
                      value={classTeacherClassId}
                    >
                      <option value="">{t("Select class")}</option>
                      {academic.classes.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>{t("Section")}{" "}<select name="section_id">
                      <option value="">{t("All sections")}</option>
                      {academic.classes.find((item) => item.id === classTeacherClassId)?.sections.map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select>
                  </label>
                  <label>{t("Teacher")}{" "}<select name="employee_public_id" required>
                      {academicTeachers.map((item) => <option key={item.id} value={item.id}>{item.employee_number} · {item.full_name}</option>)}
                    </select>
                  </label>
                  <label>{t("Starts on")}<input defaultValue={new Date().toISOString().slice(0, 10)} name="starts_on" required type="date" /></label>
                  <button disabled={busy || !academic.sessions.length || !academic.classes.length || !academicTeachers.length} type="submit">
                    {t("Assign teacher")}{" "}</button>
                  {!academicTeachers.length && <p className="field-hint">{t("Add an active teacher employee record before assigning class teachers.")}</p>}
                </form>
              </div>
              <div className="setup-grid">
                <form onSubmit={(event) => void updateAcademicItem(event, "year")}>
                  <h3>{t("Update academic year")}</h3>
                  <label>{t("Year")}{" "}<select
                      name="public_id"
                      onChange={(event) => setYearEditorId(event.target.value)}
                      required
                      value={yearEditorId}
                    >
                      <option value="">{t("Select academic year")}</option>
                      {academic.academic_years.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  {(() => {
                    const year = academic.academic_years.find((item) => item.id === yearEditorId);
                    return (
                      <>
                        <label>{t("Name")}<input defaultValue={year?.name ?? ""} key={`${yearEditorId}-year-name`} name="name" required /></label>
                        <label>{t("Starts")}<input defaultValue={year?.starts_on ?? ""} key={`${yearEditorId}-year-starts`} name="starts_on" required type="date" /></label>
                        <label>{t("Ends")}<input defaultValue={year?.ends_on ?? ""} key={`${yearEditorId}-year-ends`} name="ends_on" required type="date" /></label>
                        <label>{t("Status")}{" "}<select defaultValue={year?.status ?? "planned"} key={`${yearEditorId}-year-status`} name="status">
                            <option value="planned">{t("Planned")}</option><option value="active">{t("Active")}</option><option value="closed">{t("Closed")}</option><option value="inactive">{t("Inactive")}</option>
                          </select>
                        </label>
                      </>
                    );
                  })()}
                  <button disabled={busy || !yearEditorId} type="submit">{t("Update year")}</button>
                </form>
                <form onSubmit={(event) => void updateAcademicItem(event, "class-level")}>
                  <h3>{t("Update class level")}</h3>
                  <label>{t("Class level")}{" "}<select
                      name="public_id"
                      onChange={(event) => setClassLevelEditorId(event.target.value)}
                      required
                      value={classLevelEditorId}
                    >
                      <option value="">{t("Select class level")}</option>
                      {academic.class_levels.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  {(() => {
                    const level = academic.class_levels.find((item) => item.id === classLevelEditorId);
                    return (
                      <>
                        <label>{t("Code")}<input defaultValue={level?.code ?? ""} key={`${classLevelEditorId}-level-code`} name="code" /></label>
                        <label>{t("Name")}<input defaultValue={level?.name ?? ""} key={`${classLevelEditorId}-level-name`} name="name" required /></label>
                        <label>{t("Name in Bengali")}<input defaultValue={level?.name_bn ?? ""} key={`${classLevelEditorId}-level-bn`} name="name_bn" /></label>
                        <label>{t("Display order")}<input defaultValue={level?.sort_order ?? 0} key={`${classLevelEditorId}-level-order`} min="0" name="sort_order" type="number" /></label>
                        <label>{t("Status")}<select defaultValue={level?.status ?? "active"} key={`${classLevelEditorId}-level-status`} name="status"><option value="active">{t("Active")}</option><option value="inactive">{t("Inactive")}</option></select></label>
                      </>
                    );
                  })()}
                  <button disabled={busy || !classLevelEditorId} type="submit">{t("Update class level")}</button>
                </form>
                <form onSubmit={(event) => void updateSession(event)}>
                  <h3>{t("Update academic session")}</h3>
                  <label>{t("Session")}{" "}<select
                      name="session_id"
                      onChange={(event) => setSessionEditorId(event.target.value)}
                      required
                      value={sessionEditorId}
                    >
                      <option value="">{t("Select session")}</option>
                      {academic.sessions.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  {(() => {
                    const session = academic.sessions.find((item) => item.id === sessionEditorId);
                    return (
                      <>
                        <label>{t("Academic year")}{" "}<select defaultValue={session?.academic_year.id ?? ""} key={`${sessionEditorId}-year`} name="academic_year_id" required>
                            {academic.academic_years.filter((item) => item.status !== "closed" && item.status !== "inactive").map((item) => (
                              <option key={item.id} value={item.id}>{item.name}</option>
                            ))}
                          </select>
                        </label>
                        <label>{t("Starts")}<input defaultValue={session?.starts_on ?? ""} key={`${sessionEditorId}-starts`} name="starts_on" required type="date" /></label>
                        <label>{t("Ends")}<input defaultValue={session?.ends_on ?? ""} key={`${sessionEditorId}-ends`} name="ends_on" required type="date" /></label>
                        <label>{t("Status")}{" "}<select defaultValue={session?.status ?? "planned"} key={`${sessionEditorId}-status`} name="status">
                            <option value="planned">{t("Planned")}</option>
                            <option value="active">{t("Active")}</option>
                            <option value="closed">{t("Closed")}</option>
                            <option value="inactive">{t("Inactive")}</option>
                          </select>
                        </label>
                      </>
                    );
                  })()}
                  <button disabled={busy || !sessionEditorId} type="submit">{t("Update session")}</button>
                </form>
                <form onSubmit={(event) => void updateCapacity(event, "class")}>
                  <h3>{t("Class capacity")}</h3>
                  <label>{t("Class")}{" "}<select
                      name="class_id"
                      onChange={(event) => setClassCapacityId(event.target.value)}
                      required
                      value={classCapacityId}
                    >
                      <option value="">{t("Select class")}</option>
                      {academic.classes.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>{t("Class level")}{" "}<select
                      defaultValue={academic.classes.find((item) => item.id === classCapacityId)?.academic_level?.id ?? ""}
                      key={`${classCapacityId}-academic-level`}
                      name="level_public_id"
                    >
                      <option value="">{t("No level")}</option>
                      {academic.class_levels.filter((item) => item.status === "active").map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select>
                  </label>
                  <label>{t("Capacity")}<input min="1" name="capacity" type="number" /></label>
                  <label>{t("Status")}<select name="status"><option value="">{t("Keep status")}</option><option value="active">{t("Active")}</option><option value="inactive">{t("Inactive")}</option></select></label>
                  <button disabled={busy || !academic.classes.length} type="submit">{t("Update class capacity")}</button>
                </form>
                <form onSubmit={(event) => void updateCapacity(event, "section")}>
                  <h3>{t("Section capacity")}</h3>
                  <label>{t("Class")}{" "}<select
                      name="class_id"
                      onChange={(event) => setClassSubjectClassId(event.target.value)}
                      required
                      value={classSubjectClassId}
                    >
                      <option value="">{t("Select class")}</option>
                      {academic.classes.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>{t("Section")}{" "}<select name="section_id" required>
                      {academic.classes.find((item) => item.id === classSubjectClassId)?.sections.map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select>
                  </label>
                  <label>{t("Capacity")}<input min="1" name="capacity" type="number" /></label>
                  <label>{t("Status")}<select name="status"><option value="">{t("Keep status")}</option><option value="active">{t("Active")}</option><option value="inactive">{t("Inactive")}</option></select></label>
                  <button disabled={busy || !classSubjectClassId} type="submit">{t("Update section capacity")}</button>
                </form>
              </div>
              <div className="setup-grid">
                <form onSubmit={(event) => void updateAcademicItem(event, "group")}>
                  <h3>{t("Group status")}</h3>
                  <label>{t("Group")}<select name="public_id" required><option value="">{t("Select group")}</option>{academic.groups.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                  <label>{t("Status")}<select name="status"><option value="active">{t("Active")}</option><option value="inactive">{t("Inactive")}</option></select></label>
                  <button disabled={busy || !academic.groups.length} type="submit">{t("Update group")}</button>
                </form>
                <form onSubmit={(event) => void updateAcademicItem(event, "shift")}>
                  <h3>{t("Shift status")}</h3>
                  <label>{t("Shift")}<select name="public_id" required><option value="">{t("Select shift")}</option>{academic.shifts.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                  <label>{t("Status")}<select name="status"><option value="active">{t("Active")}</option><option value="inactive">{t("Inactive")}</option></select></label>
                  <button disabled={busy || !academic.shifts.length} type="submit">{t("Update shift")}</button>
                </form>
              </div>
              <div className="setup-grid">
                <form onSubmit={(event) => void updateCatalogEntry(event, "department")}>
                  <h3>{t("Update department")}</h3>
                  <label>{t("Department")}{" "}<select
                      name="public_id"
                      onChange={(event) => setDepartmentEditorId(event.target.value)}
                      required
                      value={departmentEditorId}
                    >
                      <option value="">{t("Select department")}</option>
                      {academic.departments.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  {(() => {
                    const department = academic.departments.find((item) => item.id === departmentEditorId);
                    return (
                      <>
                        <label>{t("Code")}<input defaultValue={department?.code ?? ""} key={`${departmentEditorId}-code`} name="code" /></label>
                        <label>{t("Name")}<input defaultValue={department?.name ?? ""} key={`${departmentEditorId}-name`} name="name" required /></label>
                        <label>{t("Name in Bengali")}<input defaultValue={department?.name_bn ?? ""} key={`${departmentEditorId}-bn`} name="name_bn" /></label>
                        <label>{t("Status")}<select defaultValue={department?.status ?? "active"} key={`${departmentEditorId}-status`} name="status"><option value="active">{t("Active")}</option><option value="inactive">{t("Inactive")}</option></select></label>
                      </>
                    );
                  })()}
                  <button disabled={busy || !departmentEditorId} type="submit">{t("Update department")}</button>
                </form>
                <form onSubmit={(event) => void updateCatalogEntry(event, "subject")}>
                  <h3>{t("Update subject")}</h3>
                  <label>{t("Subject")}{" "}<select
                      name="public_id"
                      onChange={(event) => setSubjectEditorId(event.target.value)}
                      required
                      value={subjectEditorId}
                    >
                      <option value="">{t("Select subject")}</option>
                      {academic.subjects.map((item) => <option key={item.id} value={item.id}>{item.code} · {item.name}</option>)}
                    </select>
                  </label>
                  {(() => {
                    const subject = academic.subjects.find((item) => item.id === subjectEditorId);
                    return (
                      <>
                        <label>{t("Code")}<input defaultValue={subject?.code ?? ""} key={`${subjectEditorId}-code`} name="code" required /></label>
                        <label>{t("Name")}<input defaultValue={subject?.name ?? ""} key={`${subjectEditorId}-name`} name="name" required /></label>
                        <label>{t("Name in Bengali")}<input defaultValue={subject?.name_bn ?? ""} key={`${subjectEditorId}-bn`} name="name_bn" /></label>
                        <label>{t("Type")}{" "}<select defaultValue={subject?.subject_type ?? "compulsory"} key={`${subjectEditorId}-type`} name="subject_type">
                            <option value="compulsory">{t("Compulsory")}</option>
                            <option value="optional">{t("Optional")}</option>
                            <option value="elective">{t("Elective")}</option>
                          </select>
                        </label>
                        <label>{t("Department")}{" "}<select defaultValue={subject?.department?.id ?? ""} key={`${subjectEditorId}-department`} name="department_public_id">
                            <option value="">{t("No department")}</option>
                            {academic.departments.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                          </select>
                        </label>
                        <label>{t("Credit hours")}<input defaultValue={subject?.credit_hours ?? ""} key={`${subjectEditorId}-credits`} min="0.01" name="credit_hours" step="0.01" type="number" /></label>
                        <label>{t("Status")}<select defaultValue={subject?.status ?? "active"} key={`${subjectEditorId}-status`} name="status"><option value="active">{t("Active")}</option><option value="inactive">{t("Inactive")}</option></select></label>
                      </>
                    );
                  })()}
                  <button disabled={busy || !subjectEditorId} type="submit">{t("Update subject")}</button>
                </form>
              </div>
              <div className="academic-summary">
                <h3>{t("Search and filter academic classes")}</h3>
                <form className="inline-form" onSubmit={(event) => void searchAcademicClasses(event)}>
                  <label>{t("Class name or level")}<input onChange={(event) => setAcademicClassSearch(event.target.value)} value={academicClassSearch} /></label>
                  <label>{t("Status")}{" "}<select onChange={(event) => setAcademicClassStatus(event.target.value)} value={academicClassStatus}>
                      <option value="">{t("All statuses")}</option><option value="active">{t("Active")}</option><option value="inactive">{t("Inactive")}</option>
                    </select>
                  </label>
                  <button disabled={busy} type="submit">{t("Search classes")}</button>
                </form>
                <div className="student-table-wrap">
                  <table className="student-table">
                    <thead><tr><th>{t("Class")}</th><th>{t("Level")}</th><th>{t("Sections")}</th><th>{t("Capacity")}</th><th>{t("Active enrollment")}</th><th>{t("Status")}</th></tr></thead>
                    <tbody>
                      {academicClassResults.map((item) => (
                        <tr key={item.id}>
                          <td>{item.name}</td>
                          <td>{item.academic_level?.name ?? item.level ?? "—"}</td>
                          <td>{item.sections.map((section) => section.name).join(", ") || "—"}</td>
                          <td>{item.capacity === null ? "—" : formatNumber(item.capacity)}</td>
                          <td>{formatNumber(item.active_enrollment_count ?? 0)}</td>
                          <td>{translateMessage(item.status)}</td>
                        </tr>
                      ))}
                      {!academicClassResults.length && <tr><td colSpan={6}>{t("No classes match this search.")}</td></tr>}
                    </tbody>
                  </table>
                </div>
                <div className="pagination">
                  <button className="button-secondary" disabled={busy || academicClassPage <= 1} onClick={() => void loadAcademicClasses(academicClassPage - 1, academicClassSearch, academicClassStatus)} type="button">{t("Previous")}</button>
                  <span>{t("Page")}{" "}{formatNumber(academicClassPage)} {t("of")}{" "}{formatNumber(academicClassLastPage)}</span>
                  <button className="button-secondary" disabled={busy || academicClassPage >= academicClassLastPage} onClick={() => void loadAcademicClasses(academicClassPage + 1, academicClassSearch, academicClassStatus)} type="button">{t("Next")}</button>
                </div>
                <h3>{t("Enrollment and capacity report")}</h3>
                <form className="inline-form" onSubmit={(event) => void loadEnrollmentReport(event)}>
                  <label>{t("Academic year")}{" "}<select name="academic_year_id">
                      <option value="">{t("All years")}</option>
                      {academic.academic_years.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>{t("Academic session")}{" "}<select name="academic_session_id">
                      <option value="">{t("All sessions")}</option>
                      {academic.sessions.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <button disabled={busy} type="submit">{t("Load report")}</button>
                </form>
                {academicReport && (
                  <>
                    <p>{formatNumber(academicReport.meta.active_enrollment_count)} {t("active enrollment(s) ·")}{" "}{formatNumber(academicReport.meta.pending_admission_count)} {t("pending admission(s)")}</p>
                    <div className="student-table-wrap">
                      <table className="student-table">
                        <thead><tr><th>{t("Class / section")}</th><th>{t("Capacity")}</th><th>{t("Active")}</th><th>{t("Pending")}</th><th>{t("Available capacity")}</th></tr></thead>
                        <tbody>{academicReport.data.map((row) => (
                          <tr key={`${row.class.id}-${row.section?.id ?? "class"}`}>
                            <td>{row.class.name}{row.section ? ` / ${row.section.name}` : ""}</td>
                            <td>{row.capacity === null ? "—" : formatNumber(row.capacity)}</td>
                            <td>{formatNumber(row.active_enrollment_count)}</td>
                            <td>{formatNumber(row.pending_admission_count)}</td>
                            <td>{row.available_capacity === null ? "—" : formatNumber(row.available_capacity)}</td>
                          </tr>
                        ))}{!academicReport.data.length && <tr><td colSpan={5}>{t("No current enrollments match this report.")}</td></tr>}</tbody>
                      </table>
                    </div>
                  </>
                )}
                <h3>{t("Configured departments and subjects")}</h3>
                <ul>{academic.departments.map((item) => <li key={item.id}>{item.code ? `${item.code} · ` : ""}{item.name}{item.name_bn ? ` / ${item.name_bn}` : ""}</li>)}</ul>
                <ul>{academic.subjects.map((item) => <li key={item.id}>{item.code} · {item.name} ({item.subject_type})</li>)}</ul>
                <h3>{t("Academic years and class levels")}</h3>
                <ul>{academic.academic_years.map((item) => <li key={item.id}>{item.name} · {formatDate(item.starts_on)} {t("to")}{" "}{formatDate(item.ends_on)} · {translateMessage(item.status)}</li>)}</ul>
                <ul>{academic.class_levels.map((item) => <li key={item.id}>{item.code ? `${item.code} · ` : ""}{item.name}{item.name_bn ? ` / ${item.name_bn}` : ""} · {translateMessage(item.status)}</li>)}</ul>
                <h3>{t("Class subject offerings")}</h3>
                <ul>{academic.class_subjects.map((item) => (
                  <li key={item.id}>{item.academic_session.name} · {item.class.name}{item.section ? ` / ${item.section.name}` : ""} · {item.subject.code} {item.subject.name} · {item.is_compulsory ? t("Compulsory") : t("Optional")}</li>
                ))}</ul>
                <h3>{t("Class teacher assignments")}</h3>
                <ul>{academic.class_teacher_assignments.map((item) => (
                  <li key={item.id}>{item.academic_session.name} · {item.class.name}{item.section ? ` / ${item.section.name}` : ""} · {item.teacher.full_name} {t("· from")}{" "}{formatDate(item.starts_on)}</li>
                ))}</ul>
              </div>
            </details>
          )}

          <section className="student-card">
            <div className="section-heading">
              <div>
                <h2>{t("Student register")}</h2>
                <p>{formatNumber(total)} {t("record(s) · select a row to view the full profile.")}</p>
              </div>
              {isInstitutionAdmin && (
                <button className="button-secondary" onClick={() => void downloadCsv()} type="button">
                  {t("Export filtered CSV")}{" "}</button>
              )}
              {isInstitutionAdmin && (
                <button className="button-secondary" onClick={() => void downloadXlsx()} type="button">
                  {t("Export filtered XLSX")}
                </button>
              )}
              {isInstitutionAdmin && (
                <button className="button-secondary" onClick={() => void downloadPdf()} type="button">
                  {t("Export filtered PDF")}
                </button>
              )}
            </div>
            <div className="student-filters">
              <label>
                {t("Search")}{" "}<input
                  onChange={(event) => { setSearch(event.target.value); setPage(1); }}
                  placeholder={t("Name, student ID, phone or guardian")}
                  value={search}
                />
              </label>
              <label>
                {t("Admission status")}{" "}<select onChange={(event) => { setStatusFilter(event.target.value); setPage(1); }} value={statusFilter}>
                  <option value="">{t("All statuses")}</option>
                  <option value="pending">{t("Pending")}</option>
                  <option value="admitted">{t("Admitted")}</option>
                  <option value="rejected">{t("Rejected")}</option>
                  <option value="withdrawn">{t("Withdrawn")}</option>
                </select>
              </label>
            </div>
            <div className="student-table-wrap">
              <table className="student-table">
                <thead>
                  <tr><th>{t("Student ID")}</th><th>{t("Name")}</th><th>{t("Academic placement")}</th><th>{t("Status")}</th></tr>
                </thead>
                <tbody>
                  {students.map((student) => (
                    <tr key={student.id}>
                      <td><button className="link-button" onClick={() => void openStudent(student.id)} type="button">{student.student_number}</button></td>
                      <td>{student.full_name}</td>
                      <td>{student.current_enrollment
                        ? `${student.current_enrollment.class.name}${student.current_enrollment.section ? ` · ${student.current_enrollment.section.name}` : ""} · Roll ${student.current_enrollment.roll_number}`
                        : "—"}</td>
                      <td><span className={`status-pill status-${student.status}`}>{translateMessage(student.status)}</span></td>
                    </tr>
                  ))}
                  {students.length === 0 && <tr><td colSpan={4}>{t("No students match these filters.")}</td></tr>}
                </tbody>
              </table>
            </div>
            <div className="pagination">
              <button className="button-secondary" disabled={page <= 1} onClick={() => setPage(page - 1)} type="button">{t("Previous")}</button>
              <span>{t("Page")}{" "}{formatNumber(page)} {t("of")}{" "}{formatNumber(lastPage)}</span>
              <button className="button-secondary" disabled={page >= lastPage} onClick={() => setPage(page + 1)} type="button">{t("Next")}</button>
            </div>
          </section>

          {isInstitutionAdmin && (
            <section className="student-card">
              <div className="section-heading">
                <div>
                  <h2>{t("Cross-institution transfer requests")}</h2>
                  <p>{t("Review outgoing transfer attestations and incoming requests approved by their source institution.")}</p>
                </div>
                <button className="button-secondary" disabled={busy} onClick={() => void loadInstitutionTransfers()} type="button">
                  {t("Refresh transfer requests")}
                </button>
              </div>
              {institutionTransfers.length === 0 ? (
                <p>{t("No cross-institution transfer requests.")}</p>
              ) : (
                <div className="transfer-request-list">
                  {institutionTransfers.map((transfer) => (
                    <article className="transfer-request" key={transfer.id}>
                      <div className="section-heading">
                        <div>
                          <h3>{transfer.snapshot?.student.full_name ?? t("Student transfer request")}</h3>
                          <p>
                            {transfer.source_institution} → {transfer.destination_institution} ·{" "}
                            {translateMessage(transfer.status)} · {formatDate(transfer.consented_at)}
                          </p>
                          <p>{t("Consent provided by")} {transfer.consentor_name}</p>
                          <p>{t("Transfer reason")}: {transfer.request_reason}</p>
                        </div>
                        {transfer.direction === "outgoing" && transfer.status === "awaiting_source_approval" && (
                          <button
                            disabled={busy}
                            onClick={() => void approveInstitutionTransfer(transfer.id)}
                            type="button"
                          >
                            {t("Approve as source institution")}
                          </button>
                        )}
                      </div>
                      {transfer.snapshot && (
                        <div className="transfer-snapshot">
                          <p>
                            {t("Academic summary")}: {transfer.snapshot.source_academic.class_name} ·{" "}
                            {transfer.snapshot.source_academic.academic_session}
                            {transfer.snapshot.source_academic.academic_year
                              ? ` · ${transfer.snapshot.source_academic.academic_year}`
                              : ""}
                          </p>
                          <p>
                            {transfer.snapshot.student.phone ?? t("No phone")} ·{" "}
                            {transfer.snapshot.student.email ?? t("No email")}
                          </p>
                          {transfer.snapshot.guardians.map((guardian, index) => (
                            <p key={`${guardian.full_name}-${index}`}>
                              {t("Guardian")}: {guardian.full_name} ({translateMessage(guardian.relationship)}) ·{" "}
                              {guardian.phone ?? t("No phone")}
                            </p>
                          ))}
                        </div>
                      )}
                      {transfer.direction === "incoming" && transfer.status === "awaiting_destination_approval" && (
                        <div className="transfer-decisions">
                          <form className="form-grid" onSubmit={(event) => void decideInstitutionTransfer(event, transfer.id, "accept")}>
                            <h4 className="field-wide">{t("Accept and admit into this institution")}</h4>
                            <label>{t("Academic session")}<select name="academic_session_id" required>
                                <option value="">{t("Select session")}</option>
                                {academic.sessions.filter((item) => item.status === "active" || item.status === "planned").map((item) => (
                                  <option key={item.id} value={item.id}>{item.name}</option>
                                ))}
                              </select>
                            </label>
                            <label>{t("Class")}<select name="class_id" required>
                                <option value="">{t("Select class")}</option>
                                {academic.classes.filter((item) => item.status === "active").map((item) => (
                                  <option key={item.id} value={item.id}>{item.name}</option>
                                ))}
                              </select>
                            </label>
                            <label>{t("Roll number")}<input name="roll_number" required /></label>
                            <label className="field-wide">{t("Decision reason")}<input name="reason" required /></label>
                            <div className="field-wide"><button disabled={busy || !academic.sessions.length || !academic.classes.length} type="submit">
                              {t("Accept transfer and approve admission")}
                            </button></div>
                          </form>
                          <form className="inline-form" onSubmit={(event) => void decideInstitutionTransfer(event, transfer.id, "reject")}>
                            <label>{t("Rejection reason")}<input name="reason" required /></label>
                            <button className="button-danger" disabled={busy} type="submit">{t("Reject transfer")}</button>
                          </form>
                        </div>
                      )}
                      {transfer.decision_reason && <p>{t("Decision reason")}: {transfer.decision_reason}</p>}
                    </article>
                  ))}
                </div>
              )}
              {transferLastPage > 1 && (
                <div className="pagination">
                  <button
                    className="button-secondary"
                    disabled={busy || transferPage <= 1}
                    onClick={() => void loadInstitutionTransfers(transferPage - 1)}
                    type="button"
                  >
                    {t("Previous")}
                  </button>
                  <span>{t("Page")} {formatNumber(transferPage)} {t("of")} {formatNumber(transferLastPage)}</span>
                  <button
                    className="button-secondary"
                    disabled={busy || transferPage >= transferLastPage}
                    onClick={() => void loadInstitutionTransfers(transferPage + 1)}
                    type="button"
                  >
                    {t("Next")}
                  </button>
                </div>
              )}
            </section>
          )}

          {isInstitutionAdmin && (
            <details className="student-card import-panel">
              <summary>{t("Bulk import admissions from CSV")}</summary>
              <p>{t("CSV rows are validated independently. Invalid rows are reported without discarding valid admissions.")}</p>
              <p className="field-hint">
                {t("Required columns: full_name, gender, date_of_birth, academic_session_id, class_id, roll_number. Use public IDs from the academic setup list for session and class columns.")}{" "}</p>
              <form className="inline-form" onSubmit={(event) => void importCsv(event)}>
                <label>{t("CSV file")}<input accept=".csv,text/csv" name="file" required type="file" /></label>
                <button disabled={busy} type="submit">{busy ? t("Importing…") : t("Import CSV")}</button>
              </form>
              {importReport && (
                <div className="import-report" role="status">
                  <strong>{importReport.imported} {t("imported,")}{" "}{importReport.errors.length} {t("row(s) need correction.")}</strong>
                  {importReport.errors.map((item) => (
                    <p key={`${item.row}-${item.errors.join("|")}`}>{t("Row")}{" "}{item.row}: {item.errors.join("; ")}</p>
                  ))}
                </div>
              )}
            </details>
          )}

          {isInstitutionAdmin && (
            <details className="student-card import-panel">
              <summary>{t("Bulk import admissions from XLSX")}</summary>
              <p>{t("XLSX rows are validated independently. Invalid rows are reported without discarding valid admissions.")}</p>
              <p className="field-hint">
                {t("Required columns: full_name, gender, date_of_birth, academic_session_id, class_id, roll_number. Use public IDs from the academic setup list for session and class columns.")}{" "}</p>
              <form className="inline-form" onSubmit={(event) => void importXlsx(event)}>
                <label>{t("XLSX file")}<input accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" name="file" required type="file" /></label>
                <button disabled={busy} type="submit">{busy ? t("Importing…") : t("Import XLSX")}</button>
              </form>
            </details>
          )}

          {isInstitutionAdmin && (
            <section className="student-card">
              <h2>{t("New admission")}</h2>
              <p>{t("Admissions are created as pending applications and require an authorized approval.")}</p>
              {(academic.sessions.length === 0 || academic.classes.length === 0) && (
                <p className="student-alert student-alert-warning">{t("Create at least one academic session and class before submitting an admission.")}</p>
              )}
              <form className="form-grid" onSubmit={(event) => void submitAdmission(event)} noValidate={false}>
              <label>{t("Student name")}<input name="full_name" required /></label>
              <label>{t("Bengali name")}<input name="full_name_bn" /></label>
              <label>{t("Student ID (leave blank to generate)")}<input name="student_number" /></label>
              <label>{t("Gender")}{" "}<select name="gender" required><option value="">{t("Select")}</option><option value="female">{t("Female")}</option><option value="male">{t("Male")}</option><option value="other">{t("Other")}</option></select>
              </label>
              <label>{t("Date of birth")}<input max={new Date().toISOString().slice(0, 10)} name="date_of_birth" required type="date" /></label>
              <label>{t("Birth registration number")}<input name="birth_registration_number" /></label>
              <label>{t("Student phone")}<input name="phone" /></label>
              <label>{t("Student email")}<input name="email" type="email" /></label>
              <label className="field-wide">{t("Address")}<textarea name="address" rows={2} /></label>
              <label>{t("Academic session")}{" "}<select name="academic_session_id" required>
                  <option value="">{t("Select session")}</option>
                  {academic.sessions.filter((session) => session.status === "active" || session.status === "planned").map((session) => <option key={session.id} value={session.id}>{session.name} · {translateMessage(session.status)}</option>)}
                </select>
              </label>
              <label>{t("Class")}{" "}<select
                  name="class_id"
                  onChange={(event) => setAdmissionClassId(event.target.value)}
                  required
                  value={admissionClassId}
                >
                  <option value="">{t("Select class")}</option>
                  {academic.classes.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                </select>
              </label>
              <label>{t("Section")}{" "}<select name="section_id"><option value="">{t("No section")}</option>{admissionSections.map((section) => <option key={section.id} value={section.id}>{section.name}</option>)}</select>
              </label>
              <label>{t("Group")}{" "}<select name="group_id"><option value="">{t("No group")}</option>{academic.groups.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select>
              </label>
              <label>{t("Shift")}{" "}<select name="shift_id"><option value="">{t("No shift")}</option>{academic.shifts.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select>
              </label>
              <label>{t("Roll number")}<input name="roll_number" required /></label>
              <h3 className="field-wide">{t("Guardian / parent")}</h3>
              <label>{t("Guardian name")}<input name="guardian_name" /></label>
              <label>{t("Relationship")}<input name="guardian_relationship" placeholder={t("Mother, father, guardian")} /></label>
              <label>{t("Guardian phone")}<input name="guardian_phone" /></label>
              <label>{t("Guardian email")}<input name="guardian_email" type="email" /></label>
              <h3 className="field-wide">{t("Photograph and admission document (optional)")}</h3>
              <label>{t("Photo")}<input accept="image/jpeg,image/png,image/webp" name="photo" type="file" /></label>
              <label>{t("Document type")}{" "}<select name="document_category"><option value="admission_form">{t("Admission form")}</option><option value="birth_certificate">{t("Birth certificate")}</option><option value="previous_academic_record">{t("Previous academic record")}</option><option value="other">{t("Other")}</option></select>
              </label>
              <label className="field-wide">{t("Document (PDF/JPEG/PNG, max 10 MB)")}<input accept=".pdf,.jpg,.jpeg,.png" name="document" type="file" /></label>
              <div className="field-wide">
                <button disabled={busy || academic.sessions.length === 0 || academic.classes.length === 0} type="submit">
                  {busy ? t("Saving…") : t("Submit admission")}
                </button>
              </div>
              </form>
            </section>
          )}

          {selectedStudent && (
            <section className="student-card student-profile">
              <div className="section-heading">
                <div>
                  <p className="eyebrow">{t("Student profile")}</p>
                  <h2>{selectedStudent.full_name} <span className="student-number">· {selectedStudent.student_number}</span></h2>
                  <span className={`status-pill status-${selectedStudent.status}`}>{translateMessage(selectedStudent.status)}</span>
                </div>
                <button className="button-secondary" onClick={() => setSelectedStudent(null)} type="button">{t("Close profile")}</button>
              </div>
              {isInstitutionAdmin && selectedStudent.photo_available && institutionId && (
                <img
                  alt={`Photograph of ${selectedStudent.full_name}`}
                  className="student-photo"
                  src={`/api/ems/students/${encodeURIComponent(selectedStudent.id)}/photo?institution_id=${encodeURIComponent(institutionId)}`}
                />
              )}
              {isInstitutionAdmin && (
                <form className="form-grid profile-form" onSubmit={(event) => void submitProfile(event)}>
                <label>{t("Name")}<input defaultValue={selectedStudent.full_name} name="full_name" required /></label>
                <label>{t("Bengali name")}<input defaultValue={selectedStudent.full_name_bn ?? ""} name="full_name_bn" /></label>
                <label>{t("Gender")}{" "}<select defaultValue={selectedStudent.gender} name="gender"><option value="female">{t("Female")}</option><option value="male">{t("Male")}</option><option value="other">{t("Other")}</option></select>
                </label>
                <label>{t("Date of birth")}<input defaultValue={selectedStudent.date_of_birth} name="date_of_birth" required type="date" /></label>
                <label>{t("Birth registration no.")}<input defaultValue={selectedStudent.birth_registration_number ?? ""} name="birth_registration_number" /></label>
                <label>{t("Phone")}<input defaultValue={selectedStudent.phone ?? ""} name="phone" /></label>
                <label>{t("Email")}<input defaultValue={selectedStudent.email ?? ""} name="email" type="email" /></label>
                <label>{t("Address")}<textarea defaultValue={selectedStudent.address ?? ""} name="address" rows={2} /></label>
                  <div className="field-wide"><button disabled={busy} type="submit">{t("Save profile changes")}</button></div>
                </form>
              )}
              <h3>{t("Guardians")}</h3>
              {selectedStudent.guardians.length === 0 ? <p>{t("No guardian record is attached.")}</p> : (
                <ul className="plain-list">{selectedStudent.guardians.map((guardian) => <li key={guardian.id}>{guardian.full_name} ({translateMessage(guardian.relationship)}) · {guardian.phone ?? t("No phone")}{guardian.is_primary ? ` · ${t("Primary")}` : ""}</li>)}</ul>
              )}
              <h3>{t("Enrollment history")}</h3>
              <ul className="plain-list">{(selectedStudent.enrollments ?? []).map((enrollment) => <li key={enrollment.id}>{enrollment.academic_session.name} · {enrollment.class.name}{enrollment.section ? ` / ${enrollment.section.name}` : ""} {t("· Roll")}{" "}{enrollment.roll_number} · {translateMessage(enrollment.status)}{enrollment.change_reason ? ` · ${enrollment.change_reason}` : ""}</li>)}</ul>
              {isInstitutionAdmin && selectedStudent.status === "pending" && (
                <div className="student-action-row">
                  <button disabled={busy} onClick={() => void studentAction("approve")} type="button">{t("Approve admission")}</button>
                  <form className="inline-form" onSubmit={(event) => { event.preventDefault(); const data = new FormData(event.currentTarget); void studentAction("reject", formString(data, "reason")); }}>
                    <label>{t("Rejection reason")}<input name="reason" required /></label>
                    <button className="button-danger" disabled={busy} type="submit">{t("Reject admission")}</button>
                  </form>
                </div>
              )}
              {isInstitutionAdmin && selectedStudent.status === "admitted" && (
                <>
                  <h3>{t("Transfer to another academic placement")}</h3>
                  <form className="form-grid" onSubmit={(event) => void submitTransfer(event)}>
                    <label>{t("Session")}<select name="academic_session_id" required>{academic.sessions.filter((item) => item.status === "active" || item.status === "planned").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                      <label>{t("Class")}<select name="class_id" onChange={(event) => setTransferClassId(event.target.value)} required value={transferClassId}><option value="">{t("Select class")}</option>{academic.classes.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                      <label>{t("Section")}<select name="section_id"><option value="">{t("No section")}</option>{transferSections.map((section) => <option key={section.id} value={section.id}>{section.name}</option>)}</select></label>
                    <label>{t("Group")}<select name="group_id"><option value="">{t("No group")}</option>{academic.groups.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                    <label>{t("Shift")}<select name="shift_id"><option value="">{t("No shift")}</option>{academic.shifts.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                    <label>{t("New roll")}<input name="roll_number" required /></label>
                    <label className="field-wide">{t("Reason")}<input name="reason" required /></label>
                    <div className="field-wide"><button disabled={busy} type="submit">{t("Record transfer")}</button></div>
                  </form>
                  <h3>{t("Cross-institution transfer")}</h3>
                  <p className="field-hint">
                    {t("This request shares only student identity/contact details, guardian details, and an academic summary. Photos, documents, attendance, fees, and medical data are not transferred.")}
                  </p>
                  <form className="form-grid" onSubmit={(event) => void submitCrossInstitutionTransfer(event)}>
                    <label className="field-wide">{t("Destination institution public ID")}<input name="destination_institution_id" required /></label>
                    <label>{t("Consent provided by")}<input
                        defaultValue={selectedStudent.guardians.find((guardian) => guardian.is_primary)?.full_name ?? ""}
                        name="consentor_name"
                        required
                      /></label>
                    <label>{t("Consent date")}<input defaultValue={new Date().toISOString().slice(0, 10)} name="consented_at" required type="date" /></label>
                    <label className="field-wide">{t("Transfer reason")}<input name="reason" required /></label>
                    <label className="field-wide consent-attestation">
                      <input name="consent_attested" required type="checkbox" />
                      {t("I confirm that consent was obtained and attest to it as the source institution administrator.")}
                    </label>
                    <div className="field-wide"><button disabled={busy} type="submit">{t("Request cross-institution transfer")}</button></div>
                  </form>
                  <form className="inline-form withdrawal-form" onSubmit={(event) => { event.preventDefault(); const data = new FormData(event.currentTarget); void studentAction("withdraw", formString(data, "reason")); }}>
                    <label>{t("Withdrawal reason")}<input name="reason" required /></label>
                    <button className="button-danger" disabled={busy} type="submit">{t("Withdraw student")}</button>
                  </form>
                </>
              )}
              {isInstitutionAdmin && (
                <>
                  <h3>{t("Admission documents")}</h3>
                  <ul className="plain-list">
                    {(selectedStudent.documents ?? []).map((document) => (
                      <li key={document.id}>
                        <a href={`/api/ems/students/${encodeURIComponent(selectedStudent.id)}/documents/${encodeURIComponent(document.id)}/download?institution_id=${encodeURIComponent(institutionId)}`}>
                          {document.original_name}
                        </a>
                        {" · "}{document.category} · {Math.ceil(document.byte_size / 1024)} {t("KB")}{" "}</li>
                    ))}
                    {selectedStudent.documents?.length === 0 && <li>{t("No admission documents uploaded.")}</li>}
                  </ul>
                  <div className="profile-uploads">
                    <form className="inline-form" onSubmit={(event) => void submitProfileUpload(event, "photo")}>
                      <label>{t("Replace photograph")}<input accept="image/jpeg,image/png,image/webp" name="photo" required type="file" /></label>
                      <button disabled={busy} type="submit">{t("Upload photo")}</button>
                    </form>
                    <form className="inline-form" onSubmit={(event) => void submitProfileUpload(event, "document")}>
                      <label>{t("Document type")}<select name="category"><option value="admission_form">{t("Admission form")}</option><option value="birth_certificate">{t("Birth certificate")}</option><option value="previous_academic_record">{t("Previous academic record")}</option><option value="other">{t("Other")}</option></select></label>
                      <label>{t("Document")}<input accept=".pdf,.jpg,.jpeg,.png" name="document" required type="file" /></label>
                      <button disabled={busy} type="submit">{t("Upload document")}</button>
                    </form>
                  </div>
                </>
              )}
              <h3>{t("Status history")}</h3>
              <ul className="plain-list">{(selectedStudent.status_history ?? []).map((item, index) => <li key={`${item.to}-${item.changed_at}-${index}`}>{translateMessage(item.from ?? "New")} → {translateMessage(item.to)} · {formatDate(item.changed_at)}{item.reason ? ` · ${item.reason}` : ""}</li>)}</ul>
            </section>
          )}

          {importReport?.errors.length ? (
            <details className="student-card import-panel">
              <summary>{t("Import row errors")}</summary>
              {importReport.errors.map((item) => <p key={item.row}>{t("Row")}{" "}{item.row}: {item.errors.join("; ")}</p>)}
            </details>
          ) : null}
        </>
      )}
    </main>
  );
}
