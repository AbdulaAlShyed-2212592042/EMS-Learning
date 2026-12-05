"use client";

import { useLocale } from "../lib/i18n";

interface ReadinessResponse {
  status: string;
  checks: Record<string, string>;
}

interface ApiReadiness {
  httpStatus: number;
  body: ReadinessResponse;
}

export default function HomeStatus({ readiness }: { readiness: ApiReadiness | null }) {
  const { t, translateMessage, formatNumber } = useLocale();
  const ready = readiness?.httpStatus === 200 && readiness.body.status === "ok";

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
