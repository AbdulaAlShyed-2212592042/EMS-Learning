"use client";

import { useEffect, useState } from "react";
import { useLocale } from "../lib/i18n";

interface ReadinessResponse {
  status: string;
  checks: Record<string, string>;
}

interface ApiReadiness {
  httpStatus: number;
  body: ReadinessResponse;
}

interface DashboardData {
  institution: {
    name: string;
    logo_available: boolean;
    logo_url: string | null;
  };
  counts: {
    students: number;
    employees: number;
    members: number;
    published_results: number;
    important_notices: number;
  };
  attendance_today: {
    students: { total: number; present: number; absent: number; late: number };
    employees: { total: number; present: number; absent: number; late: number };
  };
  finance: {
    outstanding_minor: number;
    currency: string;
  };
}

interface Membership {
  status: string;
  institution: { id: string; name: string; status: string };
}

interface CurrentUser {
  memberships: Membership[];
}

export default function HomeStatus({ readiness }: { readiness: ApiReadiness | null }) {
  const { t, translateMessage, formatNumber } = useLocale();
  const [dashboard, setDashboard] = useState<DashboardData | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [uploadError, setUploadError] = useState("");
  const [uploading, setUploading] = useState(false);
  const ready = readiness?.httpStatus === 200 && readiness.body.status === "ok";

  useEffect(() => {
    void (async () => {
      try {
        const meResponse = await fetch("/api/ems/auth/me", {
          headers: { Accept: "application/json" },
        });
        if (!meResponse.ok) return;
        const mePayload = await meResponse.json() as { data: CurrentUser };
        const chosen = mePayload.data.memberships.find((membership) =>
          membership.status === "active" && membership.institution.status === "active",
        );
        if (!chosen) return;
        setInstitutionId(chosen.institution.id);
        const dashboardResponse = await fetch("/api/ems/institution/dashboard", {
          headers: {
            Accept: "application/json",
            "X-Institution-ID": chosen.institution.id,
          },
        });
        if (!dashboardResponse.ok) return;
        const dashboardPayload = await dashboardResponse.json() as { data: DashboardData };
        setDashboard(dashboardPayload.data);
      } catch {
        setDashboard(null);
      }
    })();
  }, []);

  async function uploadLogo(file: File | null) {
    if (!file || !institutionId) return;
    setUploading(true);
    setUploadError("");
    try {
      const form = new FormData();
      form.set("logo", file);
      const response = await fetch(`/api/ems/institution/logo?institution_id=${encodeURIComponent(institutionId)}`, {
        method: "POST",
        headers: { Accept: "application/json" },
        body: form,
      });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok) {
        throw new Error((payload as { message?: string }).message ?? "Logo could not be uploaded.");
      }
      setDashboard((current) => current ? {
        ...current,
        institution: {
          ...current.institution,
          logo_available: true,
          logo_url: `/api/ems/institution/logo?institution_id=${encodeURIComponent(institutionId)}`,
        },
      } : current);
    } catch (error) {
      setUploadError(error instanceof Error ? error.message : "Logo could not be uploaded.");
    } finally {
      setUploading(false);
    }
  }

  return (
    <main className="dashboard-page">
      <section className="dashboard-hero">
        <div className="dashboard-hero-copy">
          <p className="eyebrow">{t("Education Management System")}</p>
          <h1>{t("Development foundation")}</h1>
          <p className="intro">{t("This status page reports live API and infrastructure readiness. It is not an institution dashboard.")}</p>
        </div>
        <div className={`dashboard-health ${ready ? "healthy" : "down"}`} role="status">
          <span className="dashboard-health-dot" aria-hidden="true" />
          <div>
            <small>{t("Service readiness")}</small>
            <strong>{readiness ? translateMessage(readiness.body.status) : t("Unavailable")}</strong>
          </div>
        </div>
      </section>

      {dashboard && (
        <section className="dashboard-module-section" aria-label={t("Institution dashboard")}>
          <div className="dashboard-section-heading">
            <div>
              <p className="eyebrow">{t("Institution")}</p>
              <h2>{dashboard.institution.name}</h2>
            </div>
          </div>
          {dashboard.institution.logo_available && (
            // eslint-disable-next-line @next/next/no-img-element
            <img
              alt={dashboard.institution.name}
              src={`/api/ems/institution/logo?institution_id=${encodeURIComponent(institutionId)}`}
              style={{ maxWidth: 180, maxHeight: 100, objectFit: "contain" }}
            />
          )}
          <label>
            {t("Institution logo")}
            <input
              accept="image/jpeg,image/png,image/webp"
              disabled={uploading}
              type="file"
              onChange={(event) => void uploadLogo(event.target.files?.[0] ?? null)}
            />
          </label>
          {uploadError && <p className="status-line" role="alert">{translateMessage(uploadError)}</p>}
          <div className="dashboard-module-grid">
            <article className="dashboard-module-card"><span>01</span><strong>{formatNumber(dashboard.counts.students)}</strong><small>{t("Students")}</small></article>
            <article className="dashboard-module-card"><span>02</span><strong>{formatNumber(dashboard.counts.employees)}</strong><small>{t("Employees")}</small></article>
            <article className="dashboard-module-card"><span>03</span><strong>{formatNumber(dashboard.counts.members)}</strong><small>{t("Members")}</small></article>
            <article className="dashboard-module-card"><span>04</span><strong>{formatNumber(dashboard.attendance_today.students.present)}</strong><small>{t("Present")} / {t("Students")}</small></article>
            <article className="dashboard-module-card"><span>05</span><strong>{formatNumber(dashboard.attendance_today.students.absent)}</strong><small>{t("Absent")} / {t("Students")}</small></article>
            <article className="dashboard-module-card"><span>06</span><strong>{formatNumber(dashboard.counts.published_results)}</strong><small>{t("Published results")}</small></article>
            <article className="dashboard-module-card"><span>07</span><strong>{formatNumber(dashboard.counts.important_notices)}</strong><small>{t("Important notices")}</small></article>
            <article className="dashboard-module-card"><span>08</span><strong>{dashboard.finance.currency} {formatNumber(dashboard.finance.outstanding_minor / 100)}</strong><small>{t("Outstanding fees")}</small></article>
          </div>
        </section>
      )}

      <section
        aria-labelledby="readiness-title"
        className={`status-card dashboard-status-card ${ready ? "status-card-ready" : "status-card-down"}`}
      >
        <div className="dashboard-status-heading">
          <div>
            <p className="eyebrow">{t("System status")}</p>
            <h2 id="readiness-title">{t("Service readiness")}</h2>
          </div>
          {readiness && <span className="dashboard-http">HTTP {formatNumber(readiness.httpStatus)}</span>}
        </div>
        {readiness ? (
          <ul className="dashboard-check-grid">
            {Object.entries(readiness.body.checks).map(([name, status]) => (
              <li key={name}>
                <span className="dashboard-check-icon" aria-hidden="true" />
                <span>{translateMessage(name)}</span>
                <strong>{translateMessage(status)}</strong>
              </li>
            ))}
          </ul>
        ) : (
          <p className="status-line">
            {t("API readiness could not be retrieved. Check that the API and its dependencies are running.")}
          </p>
        )}
      </section>

      <section className="dashboard-module-section">
        <div className="dashboard-section-heading">
          <div>
            <p className="eyebrow">{t("Workspaces")}</p>
            <h2>{t("Manage your institution")}</h2>
          </div>
          <p>{t("No student, institution, or payment records are shown by this foundation page.")}</p>
        </div>
        <div className="dashboard-module-grid">
          <a className="dashboard-module-card" href="/students"><span>01</span><strong>{t("Open student management")}</strong><small>{t("Admissions, profiles and guardians")}</small></a>
          <a className="dashboard-module-card" href="/academic-records"><span>02</span><strong>{t("Open student academic records")}</strong><small>{t("Progression and academic history")}</small></a>
          <a className="dashboard-module-card" href="/employees"><span>03</span><strong>{t("Open teacher and employee management")}</strong><small>{t("Employees, assignments and leave")}</small></a>
          <a className="dashboard-module-card" href="/attendance"><span>04</span><strong>{t("Open attendance management")}</strong><small>{t("Daily marking and reports")}</small></a>
          <a className="dashboard-module-card" href="/finance"><span>05</span><strong>{t("Open fees and payments")}</strong><small>{t("Invoices, receipts and balances")}</small></a>
          <a className="dashboard-module-card" href="/examinations"><span>06</span><strong>{t("Examinations and results")}</strong><small>{t("Marks, grading and publication")}</small></a>
        </div>
      </section>
    </main>
  );
}
