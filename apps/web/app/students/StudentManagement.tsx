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
      setNotice(`${kind === "department" ? "Department" : "Subject"} updated.`);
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
      setNotice(`${kind === "class" ? "Class" : "Section"} capacity updated.`);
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
      setNotice(`${type === "photo" ? "Photograph" : "Document"} uploaded privately.`);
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

  if (loading) {
    return <main className="student-page"><p role="status">Loading EMS account…</p></main>;
  }

  if (!user) {
    return (
      <main className="student-page student-login">
        <header className="student-header">
          <p className="eyebrow">Education Management System</p>
          <h1>Student management</h1>
          <p>Sign in with your institution administrator account to continue.</p>
        </header>
        {error && <ApiError>{error}</ApiError>}
        <form className="student-card form-grid" onSubmit={handleLogin}>
          <label>
            Email address
            <input autoComplete="username" name="email" required type="email" />
          </label>
          <label>
            Password
            <input autoComplete="current-password" name="password" required type="password" />
          </label>
          <button disabled={busy} type="submit">{busy ? "Signing in…" : "Sign in"}</button>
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
          <p className="eyebrow">Education Management System</p>
          <h1>Student management</h1>
          <p>Admissions, academic placement, student profiles and history.</p>
        </div>
        <div className="student-account">
          <span>{user.name} · {user.email}</span>
          <a className="button-secondary" href="/academic-records">
            Academic records
          </a>
          <button className="button-secondary" disabled={busy} onClick={handleLogout} type="button">
            Sign out
          </button>
        </div>
      </header>

      {error && <ApiError>{error}</ApiError>}
      {notice && <p className="student-alert student-alert-success" role="status">{notice}</p>}

      {activeMemberships.length === 0 ? (
        <section className="student-card">
          <h2>No active institution</h2>
          {pendingMemberships.length > 0 ? (
            <p>
              Your institution registration is awaiting platform approval. You can sign in again
              later to check its status.
            </p>
          ) : (
            <p>This account does not currently have an active institution membership.</p>
          )}
          {pendingMemberships.map((membership) => (
            <p key={membership.id}>
              {membership.institution.name}: <strong>{membership.institution.status}</strong>
            </p>
          ))}
        </section>
      ) : (
        <>
          <section className="student-toolbar student-card">
            <label>
              Institution
              <select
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
              Role: <strong>{currentMembership?.roles.join(", ") || "member"}</strong>
            </p>
          </section>

          {isInstitutionAdmin && (
            <details className="student-card academic-setup">
              <summary>Academic structure setup</summary>
              <p>Manage tenant-specific academic years, sessions, class levels, classes, sections, subjects and assignments. Year and level names remain configurable for this institution's school, college or madrasa structure.</p>
              <div className="setup-grid">
                <form onSubmit={(event) => void submitAcademicYear(event)}>
                  <h3>Academic year</h3>
                  <label>Name<input name="name" required /></label>
                  <label>Starts<input name="starts_on" required type="date" /></label>
                  <label>Ends<input name="ends_on" required type="date" /></label>
                  <label>Status
                    <select name="status"><option value="planned">Planned</option><option value="active">Active</option></select>
                  </label>
                  <button disabled={busy} type="submit">Add academic year</button>
                </form>
                <form onSubmit={(event) => void submitAcademicSetup(event, "academic-sessions")}>
                  <h3>Academic session</h3>
                  <label>Academic year
                    <select name="academic_year_id" required>
                      <option value="">Select academic year</option>
                      {academic.academic_years.filter((item) => item.status !== "closed" && item.status !== "inactive").map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select>
                  </label>
                  <label>Name<input name="name" required /></label>
                  <label>Starts<input name="starts_on" required type="date" /></label>
                  <label>Ends<input name="ends_on" required type="date" /></label>
                  <label>Status
                    <select name="status"><option value="planned">Planned</option><option value="active">Active</option><option value="closed">Closed</option><option value="inactive">Inactive</option></select>
                  </label>
                  <button disabled={busy || !academic.academic_years.some((item) => item.status !== "closed" && item.status !== "inactive")} type="submit">Add session</button>
                </form>
                <form onSubmit={(event) => void submitClassLevel(event)}>
                  <h3>Class level</h3>
                  <label>Code (optional)<input name="code" /></label>
                  <label>Name<input name="name" required /></label>
                  <label>Name in Bengali<input name="name_bn" /></label>
                  <label>Display order<input min="0" name="sort_order" type="number" defaultValue="0" /></label>
                  <label>Status<select name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
                  <button disabled={busy} type="submit">Add class level</button>
                </form>
                <form onSubmit={(event) => void submitAcademicSetup(event, "academic-classes")}>
                  <h3>Class</h3>
                  <label>Name<input name="name" required /></label>
                  <label>Class level
                    <select name="level_public_id">
                      <option value="">No level</option>
                      {academic.class_levels.filter((item) => item.status === "active").map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select>
                  </label>
                  <label>Capacity<input min="1" name="capacity" type="number" /></label>
                  <button disabled={busy} type="submit">Add class</button>
                </form>
                <form onSubmit={(event) => void submitSection(event)}>
                  <h3>Section</h3>
                  <label>Class
                    <select name="class_id" required>
                      {academic.classes.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>Name<input name="name" required /></label>
                  <label>Capacity<input min="1" name="capacity" type="number" /></label>
                  <button disabled={busy || academic.classes.length === 0} type="submit">Add section</button>
                </form>
                <form onSubmit={(event) => void submitAcademicSetup(event, "academic-groups")}>
                  <h3>Group</h3>
                  <label>Name<input name="name" required /></label>
                  <button disabled={busy} type="submit">Add group</button>
                </form>
                <form onSubmit={(event) => void submitAcademicSetup(event, "academic-shifts")}>
                  <h3>Shift</h3>
                  <label>Name<input name="name" required /></label>
                  <button disabled={busy} type="submit">Add shift</button>
                </form>
              </div>
              <div className="setup-grid">
                <form onSubmit={(event) => void submitDepartment(event)}>
                  <h3>Department</h3>
                  <label>Code<input name="code" /></label>
                  <label>Name<input name="name" required /></label>
                  <label>Name in Bengali<input name="name_bn" /></label>
                  <label>Status<select name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
                  <button disabled={busy} type="submit">Add department</button>
                </form>
                <form onSubmit={(event) => void submitSubject(event)}>
                  <h3>Subject</h3>
                  <label>Code<input name="code" required /></label>
                  <label>Name<input name="name" required /></label>
                  <label>Name in Bengali<input name="name_bn" /></label>
                  <label>Type
                    <select name="subject_type">
                      <option value="compulsory">Compulsory</option>
                      <option value="optional">Optional</option>
                      <option value="elective">Elective</option>
                    </select>
                  </label>
                  <label>Department
                    <select name="department_public_id">
                      <option value="">No department</option>
                      {academic.departments.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>Credit hours<input min="0.01" name="credit_hours" step="0.01" type="number" /></label>
                  <label>Status<select name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
                  <button disabled={busy} type="submit">Add subject</button>
                </form>
                <form onSubmit={(event) => void submitClassSubject(event)}>
                  <h3>Assign subject to class</h3>
                  <label>Academic session
                    <select name="academic_session_id" required>
                      {academic.sessions.filter((item) => item.status === "active" || item.status === "planned").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>Class
                    <select
                      name="class_id"
                      onChange={(event) => setClassSubjectClassId(event.target.value)}
                      required
                      value={classSubjectClassId}
                    >
                      <option value="">Select class</option>
                      {academic.classes.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>Section (optional)
                    <select name="section_id">
                      <option value="">All class sections</option>
                      {(academic.classes.find((item) => item.id === classSubjectClassId)?.sections ?? [])
                        .filter((item) => item.status === "active")
                        .map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>Subject
                    <select name="subject_public_id" required>
                      {academic.subjects.map((item) => <option key={item.id} value={item.id}>{item.code} · {item.name}</option>)}
                    </select>
                  </label>
                  <label>Requirement
                    <select name="is_compulsory">
                      <option value="true">Compulsory</option>
                      <option value="false">Optional / elective</option>
                    </select>
                  </label>
                  <label>Credit hours<input min="0" name="credit_hours" step="0.25" type="number" /></label>
                  <button disabled={busy || !academic.sessions.length || !academic.classes.length || !academic.subjects.length} type="submit">
                    Save class subject
                  </button>
                </form>
                <form onSubmit={(event) => void submitClassTeacher(event)}>
                  <h3>Assign class teacher</h3>
                  <label>Academic session
                    <select name="academic_session_id" required>
                      {academic.sessions.filter((item) => item.status === "active" || item.status === "planned").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>Class
                    <select
                      name="class_id"
                      onChange={(event) => setClassTeacherClassId(event.target.value)}
                      required
                      value={classTeacherClassId}
                    >
                      <option value="">Select class</option>
                      {academic.classes.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>Section
                    <select name="section_id">
                      <option value="">All sections</option>
                      {academic.classes.find((item) => item.id === classTeacherClassId)?.sections.map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select>
                  </label>
                  <label>Teacher
                    <select name="employee_public_id" required>
                      {academicTeachers.map((item) => <option key={item.id} value={item.id}>{item.employee_number} · {item.full_name}</option>)}
                    </select>
                  </label>
                  <label>Starts on<input defaultValue={new Date().toISOString().slice(0, 10)} name="starts_on" required type="date" /></label>
                  <button disabled={busy || !academic.sessions.length || !academic.classes.length || !academicTeachers.length} type="submit">
                    Assign teacher
                  </button>
                  {!academicTeachers.length && <p className="field-hint">Add an active teacher employee record before assigning class teachers.</p>}
                </form>
              </div>
              <div className="setup-grid">
                <form onSubmit={(event) => void updateAcademicItem(event, "year")}>
                  <h3>Update academic year</h3>
                  <label>Year
                    <select
                      name="public_id"
                      onChange={(event) => setYearEditorId(event.target.value)}
                      required
                      value={yearEditorId}
                    >
                      <option value="">Select academic year</option>
                      {academic.academic_years.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  {(() => {
                    const year = academic.academic_years.find((item) => item.id === yearEditorId);
                    return (
                      <>
                        <label>Name<input defaultValue={year?.name ?? ""} key={`${yearEditorId}-year-name`} name="name" required /></label>
                        <label>Starts<input defaultValue={year?.starts_on ?? ""} key={`${yearEditorId}-year-starts`} name="starts_on" required type="date" /></label>
                        <label>Ends<input defaultValue={year?.ends_on ?? ""} key={`${yearEditorId}-year-ends`} name="ends_on" required type="date" /></label>
                        <label>Status
                          <select defaultValue={year?.status ?? "planned"} key={`${yearEditorId}-year-status`} name="status">
                            <option value="planned">Planned</option><option value="active">Active</option><option value="closed">Closed</option><option value="inactive">Inactive</option>
                          </select>
                        </label>
                      </>
                    );
                  })()}
                  <button disabled={busy || !yearEditorId} type="submit">Update year</button>
                </form>
                <form onSubmit={(event) => void updateAcademicItem(event, "class-level")}>
                  <h3>Update class level</h3>
                  <label>Class level
                    <select
                      name="public_id"
                      onChange={(event) => setClassLevelEditorId(event.target.value)}
                      required
                      value={classLevelEditorId}
                    >
                      <option value="">Select class level</option>
                      {academic.class_levels.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  {(() => {
                    const level = academic.class_levels.find((item) => item.id === classLevelEditorId);
                    return (
                      <>
                        <label>Code<input defaultValue={level?.code ?? ""} key={`${classLevelEditorId}-level-code`} name="code" /></label>
                        <label>Name<input defaultValue={level?.name ?? ""} key={`${classLevelEditorId}-level-name`} name="name" required /></label>
                        <label>Name in Bengali<input defaultValue={level?.name_bn ?? ""} key={`${classLevelEditorId}-level-bn`} name="name_bn" /></label>
                        <label>Display order<input defaultValue={level?.sort_order ?? 0} key={`${classLevelEditorId}-level-order`} min="0" name="sort_order" type="number" /></label>
                        <label>Status<select defaultValue={level?.status ?? "active"} key={`${classLevelEditorId}-level-status`} name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
                      </>
                    );
                  })()}
                  <button disabled={busy || !classLevelEditorId} type="submit">Update class level</button>
                </form>
                <form onSubmit={(event) => void updateSession(event)}>
                  <h3>Update academic session</h3>
                  <label>Session
                    <select
                      name="session_id"
                      onChange={(event) => setSessionEditorId(event.target.value)}
                      required
                      value={sessionEditorId}
                    >
                      <option value="">Select session</option>
                      {academic.sessions.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  {(() => {
                    const session = academic.sessions.find((item) => item.id === sessionEditorId);
                    return (
                      <>
                        <label>Academic year
                          <select defaultValue={session?.academic_year.id ?? ""} key={`${sessionEditorId}-year`} name="academic_year_id" required>
                            {academic.academic_years.filter((item) => item.status !== "closed" && item.status !== "inactive").map((item) => (
                              <option key={item.id} value={item.id}>{item.name}</option>
                            ))}
                          </select>
                        </label>
                        <label>Starts<input defaultValue={session?.starts_on ?? ""} key={`${sessionEditorId}-starts`} name="starts_on" required type="date" /></label>
                        <label>Ends<input defaultValue={session?.ends_on ?? ""} key={`${sessionEditorId}-ends`} name="ends_on" required type="date" /></label>
                        <label>Status
                          <select defaultValue={session?.status ?? "planned"} key={`${sessionEditorId}-status`} name="status">
                            <option value="planned">Planned</option>
                            <option value="active">Active</option>
                            <option value="closed">Closed</option>
                            <option value="inactive">Inactive</option>
                          </select>
                        </label>
                      </>
                    );
                  })()}
                  <button disabled={busy || !sessionEditorId} type="submit">Update session</button>
                </form>
                <form onSubmit={(event) => void updateCapacity(event, "class")}>
                  <h3>Class capacity</h3>
                  <label>Class
                    <select
                      name="class_id"
                      onChange={(event) => setClassCapacityId(event.target.value)}
                      required
                      value={classCapacityId}
                    >
                      <option value="">Select class</option>
                      {academic.classes.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>Class level
                    <select
                      defaultValue={academic.classes.find((item) => item.id === classCapacityId)?.academic_level?.id ?? ""}
                      key={`${classCapacityId}-academic-level`}
                      name="level_public_id"
                    >
                      <option value="">No level</option>
                      {academic.class_levels.filter((item) => item.status === "active").map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select>
                  </label>
                  <label>Capacity<input min="1" name="capacity" type="number" /></label>
                  <label>Status<select name="status"><option value="">Keep status</option><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
                  <button disabled={busy || !academic.classes.length} type="submit">Update class capacity</button>
                </form>
                <form onSubmit={(event) => void updateCapacity(event, "section")}>
                  <h3>Section capacity</h3>
                  <label>Class
                    <select
                      name="class_id"
                      onChange={(event) => setClassSubjectClassId(event.target.value)}
                      required
                      value={classSubjectClassId}
                    >
                      <option value="">Select class</option>
                      {academic.classes.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>Section
                    <select name="section_id" required>
                      {academic.classes.find((item) => item.id === classSubjectClassId)?.sections.map((item) => (
                        <option key={item.id} value={item.id}>{item.name}</option>
                      ))}
                    </select>
                  </label>
                  <label>Capacity<input min="1" name="capacity" type="number" /></label>
                  <label>Status<select name="status"><option value="">Keep status</option><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
                  <button disabled={busy || !classSubjectClassId} type="submit">Update section capacity</button>
                </form>
              </div>
              <div className="setup-grid">
                <form onSubmit={(event) => void updateAcademicItem(event, "group")}>
                  <h3>Group status</h3>
                  <label>Group<select name="public_id" required><option value="">Select group</option>{academic.groups.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                  <label>Status<select name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
                  <button disabled={busy || !academic.groups.length} type="submit">Update group</button>
                </form>
                <form onSubmit={(event) => void updateAcademicItem(event, "shift")}>
                  <h3>Shift status</h3>
                  <label>Shift<select name="public_id" required><option value="">Select shift</option>{academic.shifts.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                  <label>Status<select name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
                  <button disabled={busy || !academic.shifts.length} type="submit">Update shift</button>
                </form>
              </div>
              <div className="setup-grid">
                <form onSubmit={(event) => void updateCatalogEntry(event, "department")}>
                  <h3>Update department</h3>
                  <label>Department
                    <select
                      name="public_id"
                      onChange={(event) => setDepartmentEditorId(event.target.value)}
                      required
                      value={departmentEditorId}
                    >
                      <option value="">Select department</option>
                      {academic.departments.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  {(() => {
                    const department = academic.departments.find((item) => item.id === departmentEditorId);
                    return (
                      <>
                        <label>Code<input defaultValue={department?.code ?? ""} key={`${departmentEditorId}-code`} name="code" /></label>
                        <label>Name<input defaultValue={department?.name ?? ""} key={`${departmentEditorId}-name`} name="name" required /></label>
                        <label>Name in Bengali<input defaultValue={department?.name_bn ?? ""} key={`${departmentEditorId}-bn`} name="name_bn" /></label>
                        <label>Status<select defaultValue={department?.status ?? "active"} key={`${departmentEditorId}-status`} name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
                      </>
                    );
                  })()}
                  <button disabled={busy || !departmentEditorId} type="submit">Update department</button>
                </form>
                <form onSubmit={(event) => void updateCatalogEntry(event, "subject")}>
                  <h3>Update subject</h3>
                  <label>Subject
                    <select
                      name="public_id"
                      onChange={(event) => setSubjectEditorId(event.target.value)}
                      required
                      value={subjectEditorId}
                    >
                      <option value="">Select subject</option>
                      {academic.subjects.map((item) => <option key={item.id} value={item.id}>{item.code} · {item.name}</option>)}
                    </select>
                  </label>
                  {(() => {
                    const subject = academic.subjects.find((item) => item.id === subjectEditorId);
                    return (
                      <>
                        <label>Code<input defaultValue={subject?.code ?? ""} key={`${subjectEditorId}-code`} name="code" required /></label>
                        <label>Name<input defaultValue={subject?.name ?? ""} key={`${subjectEditorId}-name`} name="name" required /></label>
                        <label>Name in Bengali<input defaultValue={subject?.name_bn ?? ""} key={`${subjectEditorId}-bn`} name="name_bn" /></label>
                        <label>Type
                          <select defaultValue={subject?.subject_type ?? "compulsory"} key={`${subjectEditorId}-type`} name="subject_type">
                            <option value="compulsory">Compulsory</option>
                            <option value="optional">Optional</option>
                            <option value="elective">Elective</option>
                          </select>
                        </label>
                        <label>Department
                          <select defaultValue={subject?.department?.id ?? ""} key={`${subjectEditorId}-department`} name="department_public_id">
                            <option value="">No department</option>
                            {academic.departments.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                          </select>
                        </label>
                        <label>Credit hours<input defaultValue={subject?.credit_hours ?? ""} key={`${subjectEditorId}-credits`} min="0.01" name="credit_hours" step="0.01" type="number" /></label>
                        <label>Status<select defaultValue={subject?.status ?? "active"} key={`${subjectEditorId}-status`} name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
                      </>
                    );
                  })()}
                  <button disabled={busy || !subjectEditorId} type="submit">Update subject</button>
                </form>
              </div>
              <div className="academic-summary">
                <h3>Search and filter academic classes</h3>
                <form className="inline-form" onSubmit={(event) => void searchAcademicClasses(event)}>
                  <label>Class name or level<input onChange={(event) => setAcademicClassSearch(event.target.value)} value={academicClassSearch} /></label>
                  <label>Status
                    <select onChange={(event) => setAcademicClassStatus(event.target.value)} value={academicClassStatus}>
                      <option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option>
                    </select>
                  </label>
                  <button disabled={busy} type="submit">Search classes</button>
                </form>
                <div className="student-table-wrap">
                  <table className="student-table">
                    <thead><tr><th>Class</th><th>Level</th><th>Sections</th><th>Capacity</th><th>Active enrollment</th><th>Status</th></tr></thead>
                    <tbody>
                      {academicClassResults.map((item) => (
                        <tr key={item.id}>
                          <td>{item.name}</td>
                          <td>{item.academic_level?.name ?? item.level ?? "—"}</td>
                          <td>{item.sections.map((section) => section.name).join(", ") || "—"}</td>
                          <td>{item.capacity ?? "—"}</td>
                          <td>{item.active_enrollment_count ?? 0}</td>
                          <td>{item.status}</td>
                        </tr>
                      ))}
                      {!academicClassResults.length && <tr><td colSpan={6}>No classes match this search.</td></tr>}
                    </tbody>
                  </table>
                </div>
                <div className="pagination">
                  <button className="button-secondary" disabled={busy || academicClassPage <= 1} onClick={() => void loadAcademicClasses(academicClassPage - 1, academicClassSearch, academicClassStatus)} type="button">Previous</button>
                  <span>Page {academicClassPage} of {academicClassLastPage}</span>
                  <button className="button-secondary" disabled={busy || academicClassPage >= academicClassLastPage} onClick={() => void loadAcademicClasses(academicClassPage + 1, academicClassSearch, academicClassStatus)} type="button">Next</button>
                </div>
                <h3>Enrollment and capacity report</h3>
                <form className="inline-form" onSubmit={(event) => void loadEnrollmentReport(event)}>
                  <label>Academic year
                    <select name="academic_year_id">
                      <option value="">All years</option>
                      {academic.academic_years.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <label>Academic session
                    <select name="academic_session_id">
                      <option value="">All sessions</option>
                      {academic.sessions.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                    </select>
                  </label>
                  <button disabled={busy} type="submit">Load report</button>
                </form>
                {academicReport && (
                  <>
                    <p>{academicReport.meta.active_enrollment_count} active enrollment(s) · {academicReport.meta.pending_admission_count} pending admission(s)</p>
                    <div className="student-table-wrap">
                      <table className="student-table">
                        <thead><tr><th>Class / section</th><th>Capacity</th><th>Active</th><th>Pending</th><th>Available capacity</th></tr></thead>
                        <tbody>{academicReport.data.map((row) => (
                          <tr key={`${row.class.id}-${row.section?.id ?? "class"}`}>
                            <td>{row.class.name}{row.section ? ` / ${row.section.name}` : ""}</td>
                            <td>{row.capacity ?? "—"}</td>
                            <td>{row.active_enrollment_count}</td>
                            <td>{row.pending_admission_count}</td>
                            <td>{row.available_capacity ?? "—"}</td>
                          </tr>
                        ))}{!academicReport.data.length && <tr><td colSpan={5}>No current enrollments match this report.</td></tr>}</tbody>
                      </table>
                    </div>
                  </>
                )}
                <h3>Configured departments and subjects</h3>
                <ul>{academic.departments.map((item) => <li key={item.id}>{item.code ? `${item.code} · ` : ""}{item.name}{item.name_bn ? ` / ${item.name_bn}` : ""}</li>)}</ul>
                <ul>{academic.subjects.map((item) => <li key={item.id}>{item.code} · {item.name} ({item.subject_type})</li>)}</ul>
                <h3>Academic years and class levels</h3>
                <ul>{academic.academic_years.map((item) => <li key={item.id}>{item.name} · {item.starts_on} to {item.ends_on} · {item.status}</li>)}</ul>
                <ul>{academic.class_levels.map((item) => <li key={item.id}>{item.code ? `${item.code} · ` : ""}{item.name}{item.name_bn ? ` / ${item.name_bn}` : ""} · {item.status}</li>)}</ul>
                <h3>Class subject offerings</h3>
                <ul>{academic.class_subjects.map((item) => (
                  <li key={item.id}>{item.academic_session.name} · {item.class.name}{item.section ? ` / ${item.section.name}` : ""} · {item.subject.code} {item.subject.name} · {item.is_compulsory ? "Compulsory" : "Optional"}</li>
                ))}</ul>
                <h3>Class teacher assignments</h3>
                <ul>{academic.class_teacher_assignments.map((item) => (
                  <li key={item.id}>{item.academic_session.name} · {item.class.name}{item.section ? ` / ${item.section.name}` : ""} · {item.teacher.full_name} · from {item.starts_on}</li>
                ))}</ul>
              </div>
            </details>
          )}

          <section className="student-card">
            <div className="section-heading">
              <div>
                <h2>Student register</h2>
                <p>{total} record(s) · select a row to view the full profile.</p>
              </div>
              {isInstitutionAdmin && (
                <button className="button-secondary" onClick={() => void downloadCsv()} type="button">
                  Export filtered CSV
                </button>
              )}
            </div>
            <div className="student-filters">
              <label>
                Search
                <input
                  onChange={(event) => { setSearch(event.target.value); setPage(1); }}
                  placeholder="Name, student ID, phone or guardian"
                  value={search}
                />
              </label>
              <label>
                Admission status
                <select onChange={(event) => { setStatusFilter(event.target.value); setPage(1); }} value={statusFilter}>
                  <option value="">All statuses</option>
                  <option value="pending">Pending</option>
                  <option value="admitted">Admitted</option>
                  <option value="rejected">Rejected</option>
                  <option value="withdrawn">Withdrawn</option>
                </select>
              </label>
            </div>
            <div className="student-table-wrap">
              <table className="student-table">
                <thead>
                  <tr><th>Student ID</th><th>Name</th><th>Academic placement</th><th>Status</th></tr>
                </thead>
                <tbody>
                  {students.map((student) => (
                    <tr key={student.id}>
                      <td><button className="link-button" onClick={() => void openStudent(student.id)} type="button">{student.student_number}</button></td>
                      <td>{student.full_name}</td>
                      <td>{student.current_enrollment
                        ? `${student.current_enrollment.class.name}${student.current_enrollment.section ? ` · ${student.current_enrollment.section.name}` : ""} · Roll ${student.current_enrollment.roll_number}`
                        : "—"}</td>
                      <td><span className={`status-pill status-${student.status}`}>{student.status}</span></td>
                    </tr>
                  ))}
                  {students.length === 0 && <tr><td colSpan={4}>No students match these filters.</td></tr>}
                </tbody>
              </table>
            </div>
            <div className="pagination">
              <button className="button-secondary" disabled={page <= 1} onClick={() => setPage(page - 1)} type="button">Previous</button>
              <span>Page {page} of {lastPage}</span>
              <button className="button-secondary" disabled={page >= lastPage} onClick={() => setPage(page + 1)} type="button">Next</button>
            </div>
          </section>

          {isInstitutionAdmin && (
            <details className="student-card import-panel">
              <summary>Bulk import admissions from CSV</summary>
              <p>CSV rows are validated independently. Invalid rows are reported without discarding valid admissions.</p>
              <p className="field-hint">
                Required columns: full_name, gender, date_of_birth, academic_session_id, class_id, roll_number.
                Use public IDs from the academic setup list for session and class columns.
              </p>
              <form className="inline-form" onSubmit={(event) => void importCsv(event)}>
                <label>CSV file<input accept=".csv,text/csv" name="file" required type="file" /></label>
                <button disabled={busy} type="submit">{busy ? "Importing…" : "Import CSV"}</button>
              </form>
              {importReport && (
                <div className="import-report" role="status">
                  <strong>{importReport.imported} imported, {importReport.errors.length} row(s) need correction.</strong>
                  {importReport.errors.map((item) => (
                    <p key={`${item.row}-${item.errors.join("|")}`}>Row {item.row}: {item.errors.join("; ")}</p>
                  ))}
                </div>
              )}
            </details>
          )}

          {isInstitutionAdmin && (
            <section className="student-card">
              <h2>New admission</h2>
              <p>Admissions are created as pending applications and require an authorized approval.</p>
              {(academic.sessions.length === 0 || academic.classes.length === 0) && (
                <p className="student-alert student-alert-warning">Create at least one academic session and class before submitting an admission.</p>
              )}
              <form className="form-grid" onSubmit={(event) => void submitAdmission(event)} noValidate={false}>
              <label>Student name<input name="full_name" required /></label>
              <label>Bengali name<input name="full_name_bn" /></label>
              <label>Student ID (leave blank to generate)<input name="student_number" /></label>
              <label>Gender
                <select name="gender" required><option value="">Select</option><option value="female">Female</option><option value="male">Male</option><option value="other">Other</option></select>
              </label>
              <label>Date of birth<input max={new Date().toISOString().slice(0, 10)} name="date_of_birth" required type="date" /></label>
              <label>Birth registration number<input name="birth_registration_number" /></label>
              <label>Student phone<input name="phone" /></label>
              <label>Student email<input name="email" type="email" /></label>
              <label className="field-wide">Address<textarea name="address" rows={2} /></label>
              <label>Academic session
                <select name="academic_session_id" required>
                  <option value="">Select session</option>
                  {academic.sessions.filter((session) => session.status === "active" || session.status === "planned").map((session) => <option key={session.id} value={session.id}>{session.name} · {session.status}</option>)}
                </select>
              </label>
              <label>Class
                <select
                  name="class_id"
                  onChange={(event) => setAdmissionClassId(event.target.value)}
                  required
                  value={admissionClassId}
                >
                  <option value="">Select class</option>
                  {academic.classes.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                </select>
              </label>
              <label>Section
                <select name="section_id"><option value="">No section</option>{admissionSections.map((section) => <option key={section.id} value={section.id}>{section.name}</option>)}</select>
              </label>
              <label>Group
                <select name="group_id"><option value="">No group</option>{academic.groups.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select>
              </label>
              <label>Shift
                <select name="shift_id"><option value="">No shift</option>{academic.shifts.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select>
              </label>
              <label>Roll number<input name="roll_number" required /></label>
              <h3 className="field-wide">Guardian / parent</h3>
              <label>Guardian name<input name="guardian_name" /></label>
              <label>Relationship<input name="guardian_relationship" placeholder="Mother, father, guardian" /></label>
              <label>Guardian phone<input name="guardian_phone" /></label>
              <label>Guardian email<input name="guardian_email" type="email" /></label>
              <h3 className="field-wide">Photograph and admission document (optional)</h3>
              <label>Photo<input accept="image/jpeg,image/png,image/webp" name="photo" type="file" /></label>
              <label>Document type
                <select name="document_category"><option value="admission_form">Admission form</option><option value="birth_certificate">Birth certificate</option><option value="previous_academic_record">Previous academic record</option><option value="other">Other</option></select>
              </label>
              <label className="field-wide">Document (PDF/JPEG/PNG, max 10 MB)<input accept=".pdf,.jpg,.jpeg,.png" name="document" type="file" /></label>
              <div className="field-wide">
                <button disabled={busy || academic.sessions.length === 0 || academic.classes.length === 0} type="submit">
                  {busy ? "Saving…" : "Submit admission"}
                </button>
              </div>
              </form>
            </section>
          )}

          {selectedStudent && (
            <section className="student-card student-profile">
              <div className="section-heading">
                <div>
                  <p className="eyebrow">Student profile</p>
                  <h2>{selectedStudent.full_name} <span className="student-number">· {selectedStudent.student_number}</span></h2>
                  <span className={`status-pill status-${selectedStudent.status}`}>{selectedStudent.status}</span>
                </div>
                <button className="button-secondary" onClick={() => setSelectedStudent(null)} type="button">Close profile</button>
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
                <label>Name<input defaultValue={selectedStudent.full_name} name="full_name" required /></label>
                <label>Bengali name<input defaultValue={selectedStudent.full_name_bn ?? ""} name="full_name_bn" /></label>
                <label>Gender
                  <select defaultValue={selectedStudent.gender} name="gender"><option value="female">Female</option><option value="male">Male</option><option value="other">Other</option></select>
                </label>
                <label>Date of birth<input defaultValue={selectedStudent.date_of_birth} name="date_of_birth" required type="date" /></label>
                <label>Birth registration no.<input defaultValue={selectedStudent.birth_registration_number ?? ""} name="birth_registration_number" /></label>
                <label>Phone<input defaultValue={selectedStudent.phone ?? ""} name="phone" /></label>
                <label>Email<input defaultValue={selectedStudent.email ?? ""} name="email" type="email" /></label>
                <label>Address<textarea defaultValue={selectedStudent.address ?? ""} name="address" rows={2} /></label>
                  <div className="field-wide"><button disabled={busy} type="submit">Save profile changes</button></div>
                </form>
              )}
              <h3>Guardians</h3>
              {selectedStudent.guardians.length === 0 ? <p>No guardian record is attached.</p> : (
                <ul className="plain-list">{selectedStudent.guardians.map((guardian) => <li key={guardian.id}>{guardian.full_name} ({guardian.relationship}) · {guardian.phone ?? "No phone"}{guardian.is_primary ? " · Primary" : ""}</li>)}</ul>
              )}
              <h3>Enrollment history</h3>
              <ul className="plain-list">{(selectedStudent.enrollments ?? []).map((enrollment) => <li key={enrollment.id}>{enrollment.academic_session.name} · {enrollment.class.name}{enrollment.section ? ` / ${enrollment.section.name}` : ""} · Roll {enrollment.roll_number} · {enrollment.status}{enrollment.change_reason ? ` · ${enrollment.change_reason}` : ""}</li>)}</ul>
              {isInstitutionAdmin && selectedStudent.status === "pending" && (
                <div className="student-action-row">
                  <button disabled={busy} onClick={() => void studentAction("approve")} type="button">Approve admission</button>
                  <form className="inline-form" onSubmit={(event) => { event.preventDefault(); const data = new FormData(event.currentTarget); void studentAction("reject", formString(data, "reason")); }}>
                    <label>Rejection reason<input name="reason" required /></label>
                    <button className="button-danger" disabled={busy} type="submit">Reject admission</button>
                  </form>
                </div>
              )}
              {isInstitutionAdmin && selectedStudent.status === "admitted" && (
                <>
                  <h3>Transfer to another academic placement</h3>
                  <form className="form-grid" onSubmit={(event) => void submitTransfer(event)}>
                    <label>Session<select name="academic_session_id" required>{academic.sessions.filter((item) => item.status === "active" || item.status === "planned").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                      <label>Class<select name="class_id" onChange={(event) => setTransferClassId(event.target.value)} required value={transferClassId}><option value="">Select class</option>{academic.classes.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                      <label>Section<select name="section_id"><option value="">No section</option>{transferSections.map((section) => <option key={section.id} value={section.id}>{section.name}</option>)}</select></label>
                    <label>Group<select name="group_id"><option value="">No group</option>{academic.groups.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                    <label>Shift<select name="shift_id"><option value="">No shift</option>{academic.shifts.filter((item) => item.status === "active").map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                    <label>New roll<input name="roll_number" required /></label>
                    <label className="field-wide">Reason<input name="reason" required /></label>
                    <div className="field-wide"><button disabled={busy} type="submit">Record transfer</button></div>
                  </form>
                  <form className="inline-form withdrawal-form" onSubmit={(event) => { event.preventDefault(); const data = new FormData(event.currentTarget); void studentAction("withdraw", formString(data, "reason")); }}>
                    <label>Withdrawal reason<input name="reason" required /></label>
                    <button className="button-danger" disabled={busy} type="submit">Withdraw student</button>
                  </form>
                </>
              )}
              {isInstitutionAdmin && (
                <>
                  <h3>Admission documents</h3>
                  <ul className="plain-list">
                    {(selectedStudent.documents ?? []).map((document) => (
                      <li key={document.id}>
                        <a href={`/api/ems/students/${encodeURIComponent(selectedStudent.id)}/documents/${encodeURIComponent(document.id)}/download?institution_id=${encodeURIComponent(institutionId)}`}>
                          {document.original_name}
                        </a>
                        {" · "}{document.category} · {Math.ceil(document.byte_size / 1024)} KB
                      </li>
                    ))}
                    {selectedStudent.documents?.length === 0 && <li>No admission documents uploaded.</li>}
                  </ul>
                  <div className="profile-uploads">
                    <form className="inline-form" onSubmit={(event) => void submitProfileUpload(event, "photo")}>
                      <label>Replace photograph<input accept="image/jpeg,image/png,image/webp" name="photo" required type="file" /></label>
                      <button disabled={busy} type="submit">Upload photo</button>
                    </form>
                    <form className="inline-form" onSubmit={(event) => void submitProfileUpload(event, "document")}>
                      <label>Document type<select name="category"><option value="admission_form">Admission form</option><option value="birth_certificate">Birth certificate</option><option value="previous_academic_record">Previous academic record</option><option value="other">Other</option></select></label>
                      <label>Document<input accept=".pdf,.jpg,.jpeg,.png" name="document" required type="file" /></label>
                      <button disabled={busy} type="submit">Upload document</button>
                    </form>
                  </div>
                </>
              )}
              <h3>Status history</h3>
              <ul className="plain-list">{(selectedStudent.status_history ?? []).map((item, index) => <li key={`${item.to}-${item.changed_at}-${index}`}>{item.from ?? "New"} → {item.to} · {new Date(item.changed_at).toLocaleString()}{item.reason ? ` · ${item.reason}` : ""}</li>)}</ul>
            </section>
          )}

          {importReport?.errors.length ? (
            <details className="student-card import-panel">
              <summary>Import row errors</summary>
              {importReport.errors.map((item) => <p key={item.row}>Row {item.row}: {item.errors.join("; ")}</p>)}
            </details>
          ) : null}
        </>
      )}
    </main>
  );
}
