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
    <main className="page">
      <header className="page-header">
        <p className="eyebrow">{t("Education Management System")}</p>
        <h1>{t("Development foundation")}</h1>
        <p className="intro">{t("This status page reports live API and infrastructure readiness. It is not an institution dashboard.")}</p>
      </header>
      <section
        aria-labelledby="readiness-title"
        className={`status-card ${ready ? "status-card-ready" : "status-card-down"}`}
      >
        <h2 id="readiness-title">{t("Service readiness")}</h2>
        {readiness ? (
          <>
            <p className="status-line" role="status">
              API: {translateMessage(readiness.body.status)} (HTTP {formatNumber(readiness.httpStatus)})
            </p>
            <ul className="checks">
              {Object.entries(readiness.body.checks).map(([name, status]) => (
                <li key={name}>
                  <span>{translateMessage(name)}</span>
                  <strong>{translateMessage(status)}</strong>
                </li>
              ))}
            </ul>
          </>
        ) : (
          <p className="status-line" role="status">
            {t("API readiness could not be retrieved. Check that the API and its dependencies are running.")}
          </p>
        )}
      </section>
      <p className="scope-note">
        {t("No student, institution, or payment records are shown by this foundation page.")}
      </p>
      <div className="home-links">
        <a className="student-entry-link" href="/students">{t("Open student management")}</a>
        <a className="student-entry-link" href="/academic-records">{t("Open student academic records")}</a>
        <a className="student-entry-link" href="/employees">{t("Open teacher and employee management")}</a>
        <a className="student-entry-link" href="/attendance">{t("Open attendance management")}</a>
        <a className="student-entry-link" href="/finance">{t("Open fees and payments")}</a>
      </div>
    </main>
  );
}
