"use client";

import { FormEvent, useEffect, useMemo, useState } from "react";
import { useLocale } from "../../lib/i18n";

interface Membership {
  status: string;
  institution: { id: string; name: string; status: string };
  roles: string[];
}
interface CurrentUser { name: string; email: string; memberships: Membership[] }
interface Envelope<T> { data: T }
interface Failure { message?: string; errors?: Record<string, string[]> }
interface Student {
  public_id: string; student_number: string; full_name: string; status: string;
}
type CertificateType = "transfer" | "character" | "testimonial" | "custom";
interface Template {
  public_id: string; certificate_type: CertificateType; name: string; content: string; status: string;
}
interface Certificate {
  public_id: string; certificate_number: string; certificate_type: CertificateType; issued_on: string;
  status: string; revocation_reason: string | null;
  student: { public_id: string; student_number: string; full_name: string };
  snapshot: { template_name: string; content: string };
}

async function requestJson<T>(path: string, options: RequestInit = {}, institutionId = ""): Promise<T> {
  const response = await fetch(`/api/ems/${path}`, {
    ...options,
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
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

const certificateTypes: CertificateType[] = ["transfer", "character", "testimonial", "custom"];

export default function CertificatesWorkspace() {
  const { t, translateMessage, formatDate } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [students, setStudents] = useState<Student[]>([]);
  const [templates, setTemplates] = useState<Template[]>([]);
  const [certificates, setCertificates] = useState<Certificate[]>([]);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const memberships = useMemo(
    () => (user?.memberships ?? []).filter((item) => item.status === "active" && item.institution.status === "active"),
    [user],
  );
  const currentRoles = memberships.find((item) => item.institution.id === institutionId)?.roles ?? [];
  const canManage = currentRoles.includes("institution_admin");

  async function loadCertificates(selectedInstitution = institutionId) {
    if (!selectedInstitution) return;
    setBusy(true);
    setError("");
    try {
      const [studentResult, templateResult, certificateResult] = await Promise.all([
        requestJson<Envelope<Student[]>>("certificates/students", {}, selectedInstitution),
        requestJson<Envelope<Template[]>>("certificates/templates", {}, selectedInstitution),
        requestJson<Envelope<Certificate[]>>("certificates", {}, selectedInstitution),
      ]);
      setStudents(studentResult.data);
      setTemplates(templateResult.data);
      setCertificates(certificateResult.data);
    } catch (requestError) {
      setError(requestError instanceof Error ? translateMessage(requestError.message) : t("Certificate records could not be loaded."));
    } finally {
      setBusy(false);
    }
  }

  useEffect(() => {
    void (async () => {
      try {
        const me = await requestJson<Envelope<CurrentUser>>("auth/me");
        setUser(me.data);
        const saved = window.localStorage.getItem("ems:selected-institution");
        const chosen = me.data.memberships.find((item) => item.institution.id === saved
          && item.status === "active" && item.institution.status === "active")
          ?? me.data.memberships.find((item) => item.status === "active" && item.institution.status === "active");
        if (chosen) {
          setInstitutionId(chosen.institution.id);
          window.localStorage.setItem("ems:selected-institution", chosen.institution.id);
        }
      } catch (requestError) {
        setError(requestError instanceof Error ? translateMessage(requestError.message) : t("Account could not be loaded."));
      } finally {
        setLoading(false);
      }
    })();
  }, [t, translateMessage]);

  useEffect(() => {
    if (institutionId) void loadCertificates(institutionId);
  }, [institutionId]);

  async function submitTemplate(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const values = Object.fromEntries(new FormData(form).entries());
    await submitAction("certificates/templates", values, t("Certificate template saved."), form);
  }

  async function submitIssue(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const values = Object.fromEntries(new FormData(form).entries());
    await submitAction("certificates/issue", values, t("Certificate issued."), form);
  }

  async function submitAction(path: string, values: Record<string, FormDataEntryValue>, success: string, form: HTMLFormElement) {
    setBusy(true);
    setError("");
    setNotice("");
    try {
      await requestJson<Envelope<unknown>>(path, { method: "POST", body: JSON.stringify(values) }, institutionId);
      form.reset();
      setNotice(success);
      await loadCertificates();
    } catch (requestError) {
      setError(requestError instanceof Error ? translateMessage(requestError.message) : t("Certificate action could not be completed."));
    } finally {
      setBusy(false);
    }
  }

  async function setTemplateStatus(template: Template) {
    setBusy(true);
    setError("");
    setNotice("");
    try {
      await requestJson<Envelope<Template>>(`certificates/templates/${template.public_id}`, {
        method: "PATCH",
        body: JSON.stringify({ status: template.status === "active" ? "inactive" : "active" }),
      }, institutionId);
      setNotice(t("Certificate template updated."));
      await loadCertificates();
    } catch (requestError) {
      setError(requestError instanceof Error ? translateMessage(requestError.message) : t("Certificate template could not be updated."));
    } finally {
      setBusy(false);
    }
  }

  async function revokeCertificate(event: FormEvent<HTMLFormElement>, certificate: Certificate) {
    event.preventDefault();
    const form = event.currentTarget;
    const reason = new FormData(form).get("reason")?.toString() ?? "";
    setBusy(true);
    setError("");
    setNotice("");
    try {
      await requestJson<Envelope<Certificate>>(`certificates/${certificate.public_id}/revoke`, {
        method: "POST",
        body: JSON.stringify({ reason }),
      }, institutionId);
      setNotice(t("Certificate revoked; its issued snapshot is preserved."));
      await loadCertificates();
    } catch (requestError) {
      setError(requestError instanceof Error ? translateMessage(requestError.message) : t("Certificate could not be revoked."));
    } finally {
      setBusy(false);
    }
  }

  if (loading) return <main className="student-page"><p role="status">{t("Loading EMS account…")}</p></main>;
  if (!user) return <main className="student-page"><h1>{t("Student certificates")}</h1><p role="alert">{translateMessage(error)}</p></main>;

  return (
    <main className="student-page">
      <header className="student-page-header">
        <div>
          <p className="eyebrow">{t("Student records")}</p>
          <h1>{t("Student certificates")}</h1>
          <p>{t("Manage tenant templates and issue printable student certificates.")}</p>
        </div>
        <label>
          {t("Institution")}
          <select value={institutionId} onChange={(event) => {
            setInstitutionId(event.target.value);
            window.localStorage.setItem("ems:selected-institution", event.target.value);
          }}>
            {memberships.map((membership) => <option key={membership.institution.id} value={membership.institution.id}>{membership.institution.name}</option>)}
          </select>
        </label>
      </header>
      {error && <p className="form-error" role="alert">{translateMessage(error)}</p>}
      {notice && <p className="form-success" role="status">{notice}</p>}
      {!canManage && <p className="notice">{t("Certificate management is restricted to institution administrators.")}</p>}

      {canManage && <section className="student-panel">
        <h2>{t("Create certificate template")}</h2>
        <p>{t("Available placeholders: {{student_name}}, {{student_name_bn}}, {{student_number}}, {{certificate_number}}, {{issue_date}}, {{custom_text}}.")}</p>
        <form className="form-grid" onSubmit={submitTemplate}>
          <label>{t("Template name")}<input name="name" required maxLength={120} /></label>
          <label>{t("Certificate type")}<select name="certificate_type" required>{certificateTypes.map((type) => <option key={type} value={type}>{t(type)}</option>)}</select></label>
          <label className="form-grid-wide">{t("Certificate text")}<textarea name="content" required maxLength={12000} rows={5} /></label>
          <button disabled={busy} type="submit">{t("Save template")}</button>
        </form>
      </section>}

      <section className="student-panel">
        <h2>{t("Certificate templates")}</h2>
        {templates.length === 0 ? <p>{t("No certificate templates yet.")}</p> : <div className="table-scroll">
          <table><thead><tr><th>{t("Name")}</th><th>{t("Certificate type")}</th><th>{t("Status")}</th>{canManage && <th>{t("Actions")}</th>}</tr></thead>
            <tbody>{templates.map((template) => <tr key={template.public_id}>
              <td>{template.name}</td><td>{t(template.certificate_type)}</td><td>{template.status === "active" ? t("Active") : t("Inactive")}</td>
              {canManage && <td><button disabled={busy} onClick={() => void setTemplateStatus(template)} type="button">{template.status === "active" ? t("Deactivate") : t("Activate")}</button></td>}
            </tr>)}</tbody>
          </table>
        </div>}
      </section>

      {canManage && <section className="student-panel">
        <h2>{t("Issue certificate")}</h2>
        <form className="form-grid" onSubmit={submitIssue}>
          <label>{t("Student")}<select name="student_public_id" required defaultValue=""><option disabled value="">{t("Select student")}</option>
            {students.map((student) => <option key={student.public_id} value={student.public_id}>{student.full_name} · {student.student_number} ({student.status === "admitted" ? t("Admitted") : t("Withdrawn")})</option>)}
          </select></label>
          <label>{t("Certificate template")}<select name="template_public_id" required defaultValue=""><option disabled value="">{t("Select template")}</option>
            {templates.filter((template) => template.status === "active").map((template) => <option key={template.public_id} value={template.public_id}>{template.name}</option>)}
          </select></label>
          <label>{t("Certificate number")}<input name="certificate_number" required maxLength={80} /></label>
          <label>{t("Issue date")}<input name="issued_on" type="date" required defaultValue={new Date().toISOString().slice(0, 10)} /></label>
          <label className="form-grid-wide">{t("Additional text")}<textarea name="custom_text" maxLength={2000} rows={3} /></label>
          <button disabled={busy || students.length === 0 || templates.every((template) => template.status !== "active")} type="submit">{t("Issue certificate")}</button>
        </form>
      </section>}

      <section className="student-panel">
        <h2>{t("Issued certificates")}</h2>
        {certificates.length === 0 ? <p>{t("No certificates have been issued.")}</p> : <div className="table-scroll">
          <table><thead><tr><th>{t("Certificate number")}</th><th>{t("Student")}</th><th>{t("Certificate type")}</th><th>{t("Issue date")}</th><th>{t("Status")}</th><th>{t("Actions")}</th></tr></thead>
            <tbody>{certificates.map((certificate) => <tr key={certificate.public_id}>
              <td>{certificate.certificate_number}</td>
              <td>{certificate.student.full_name} · {certificate.student.student_number}</td>
              <td>{t(certificate.certificate_type)}</td>
              <td>{formatDate(certificate.issued_on)}</td>
              <td>{translateMessage(certificate.status)}{certificate.revocation_reason ? `: ${certificate.revocation_reason}` : ""}</td>
              <td>
                <a href={`/api/ems/certificates/${certificate.public_id}/pdf`} target="_blank" rel="noreferrer">{t("Print / download PDF")}</a>
                {canManage && certificate.status === "issued" && <form onSubmit={(event) => void revokeCertificate(event, certificate)}>
                  <label>{t("Revocation reason")}<input name="reason" minLength={10} maxLength={1000} required /></label>
                  <button disabled={busy} type="submit">{t("Revoke")}</button>
                </form>}
              </td>
            </tr>)}</tbody>
          </table>
        </div>}
      </section>
    </main>
  );
}
