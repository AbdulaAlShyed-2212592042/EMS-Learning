interface ReadinessResponse {
  status: string;
  checks: Record<string, string>;
}

interface ApiReadiness {
  httpStatus: number;
  body: ReadinessResponse;
}

export const dynamic = "force-dynamic";

async function getApiReadiness(): Promise<ApiReadiness | null> {
  const apiBaseUrl =
    process.env.EMS_API_INTERNAL_URL ?? "http://127.0.0.1:8000/api/v1";
  const endpoint = `${apiBaseUrl.replace(/\/$/, "")}/health/ready`;

  try {
    const response = await fetch(endpoint, { cache: "no-store" });
    const body = (await response.json()) as ReadinessResponse;

    return { httpStatus: response.status, body };
  } catch (error) {
    console.error("EMS API readiness request failed.", error);

    return null;
  }
}

export default async function Home() {
  const readiness = await getApiReadiness();
  const ready = readiness?.httpStatus === 200 && readiness.body.status === "ok";

  return (
    <main className="page">
      <header className="page-header">
        <p className="eyebrow">Education Management System</p>
        <h1>Development foundation</h1>
        <p className="intro">
          This status page reports live API and infrastructure readiness. It is
          not an institution dashboard.
        </p>
      </header>

      <section
        aria-labelledby="readiness-title"
        className={`status-card ${ready ? "status-card-ready" : "status-card-down"}`}
      >
        <h2 id="readiness-title">Service readiness</h2>
        {readiness ? (
          <>
            <p className="status-line" role="status">
              API: {readiness.body.status} (HTTP {readiness.httpStatus})
            </p>
            <ul className="checks">
              {Object.entries(readiness.body.checks).map(([name, status]) => (
                <li key={name}>
                  <span>{name}</span>
                  <strong>{status}</strong>
                </li>
              ))}
            </ul>
          </>
        ) : (
          <p className="status-line" role="status">
            API readiness could not be retrieved. Check that the API and its
            dependencies are running.
          </p>
        )}
      </section>

      <p className="scope-note">
        No student, institution, or payment records are shown by this
        foundation page.
      </p>
      <a className="student-entry-link" href="/students">
        Open student management
      </a>
      <a className="student-entry-link" href="/academic-records">
        Open student academic records
      </a>
      <a className="student-entry-link" href="/employees">
        Open teacher and employee management
      </a>
      <a className="student-entry-link" href="/attendance">
        Open attendance management
      </a>
      <a className="student-entry-link" href="/finance">
        Open fees and payments
      </a>
    </main>
  );
}
