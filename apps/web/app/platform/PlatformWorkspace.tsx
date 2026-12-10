"use client";

import { FormEvent, useEffect, useState } from "react";
import { useLocale } from "../../lib/i18n";

interface CurrentUser { name: string }
interface Envelope<T> { data: T }
interface Institution {
  id: string;
  name: string;
  type: string;
  status: string;
  subscription: { status: string; plan: string | null; ends_on: string | null; grace_ends_on: string | null; read_only: boolean } | null;
}
interface Plan {
  public_id: string;
  code: string;
  name: string;
  price_minor: number;
  currency: string;
  billing_period: string;
  trial_days: number;
  grace_days: number;
  student_limit: number | null;
  staff_limit: number | null;
  is_active: boolean;
}
interface Ticket {
  public_id: string;
  subject: string;
  category: string;
  priority: string;
  status: string;
  created_at: string;
}

interface SystemReport {
  institutions: { total: number; active: number; pending: number; inactive: number };
  subscriptions: { total: number; trial: number; active: number; grace: number; expired: number; cancelled: number; read_only: number };
  users: { active_memberships: number; students: number; employees: number };
  support: { open_tickets: number; resolved_tickets: number };
}

interface PlatformSetting {
  key: string;
  value: string | null;
}

async function requestJson<T>(path: string, options: RequestInit = {}): Promise<T> {
  const response = await fetch(`/api/ems/${path}`, {
    ...options,
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      ...(options.headers ?? {}),
    },
  });
  const payload = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error((payload as { message?: string }).message ?? `Request failed (${response.status}).`);
  return payload as T;
}

export default function PlatformWorkspace() {
  const { t, translateMessage } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutions, setInstitutions] = useState<Institution[]>([]);
  const [plans, setPlans] = useState<Plan[]>([]);
  const [tickets, setTickets] = useState<Ticket[]>([]);
  const [report, setReport] = useState<SystemReport | null>(null);
  const [settings, setSettings] = useState<PlatformSetting[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  useEffect(() => {
    void (async () => {
      try {
        const me = await requestJson<Envelope<CurrentUser>>("auth/me");
        setUser(me.data);
        await loadPlatform();
      } catch (requestError) {
        setError(requestError instanceof Error ? requestError.message : "Platform account could not be loaded.");
      }
    })();
  }, []);

  async function loadPlatform() {
    setBusy(true);
    setError("");
    try {
      const [institutionResponse, planResponse, ticketResponse, reportResponse, settingsResponse] = await Promise.all([
        requestJson<{ data: Institution[] }>("platform/institutions"),
        requestJson<Envelope<Plan[]>>("platform/plans"),
        requestJson<{ data: Ticket[] }>("platform/support/tickets"),
        requestJson<Envelope<SystemReport>>("platform/report"),
        requestJson<Envelope<PlatformSetting[]>>("platform/settings"),
      ]);
      setInstitutions(institutionResponse.data);
      setPlans(planResponse.data);
      setTickets(ticketResponse.data);
      setReport(reportResponse.data);
      setSettings(settingsResponse.data);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Platform data could not be loaded.");
    } finally {
      setBusy(false);
    }
  }

  async function createPlan(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setBusy(true);
    setError("");
    try {
      await requestJson<Envelope<Plan>>("platform/plans", {
        method: "POST",
        body: JSON.stringify({
          code: form.get("code"),
          name: form.get("name"),
          price_minor: Number(form.get("price_minor")),
          billing_period: form.get("billing_period"),
          trial_days: Number(form.get("trial_days")),
          grace_days: Number(form.get("grace_days")),
        }),
      });
      event.currentTarget.reset();
      setNotice("Subscription plan created.");
      await loadPlatform();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Subscription plan could not be saved.");
    } finally {
      setBusy(false);
    }
  }

  async function approve(institutionId: string) {
    setBusy(true);
    setError("");
    try {
      await requestJson<Envelope<unknown>>(`platform/institutions/${institutionId}/approve`, { method: "POST", body: "{}" });
      setNotice("Institution approved.");
      await loadPlatform();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Institution could not be approved.");
    } finally {
      setBusy(false);
    }
  }

  async function setSubscription(institutionId: string, status: string) {
    setBusy(true);
    setError("");
    try {
      await requestJson<Envelope<unknown>>(`platform/institutions/${institutionId}/subscription`, {
        method: "PATCH",
        body: JSON.stringify({ status, read_only: status === "expired" || status === "cancelled" }),
      });
      setNotice("Subscription updated.");
      await loadPlatform();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Subscription could not be updated.");
    } finally {
      setBusy(false);
    }
  }

  async function updateSettings(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setBusy(true);
    setError("");
    try {
      const response = await requestJson<Envelope<PlatformSetting[]>>("platform/settings", {
        method: "PATCH",
        body: JSON.stringify({
          platform_name: form.get("platform_name"),
          support_email: form.get("support_email") || null,
          default_trial_days: Number(form.get("default_trial_days")),
          default_grace_days: Number(form.get("default_grace_days")),
        }),
      });
      setSettings(response.data);
      setNotice("Platform settings updated.");
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Platform settings could not be saved.");
    } finally {
      setBusy(false);
    }
  }

  function settingValue(key: string, fallback = ""): string {
    return settings.find((setting) => setting.key === key)?.value ?? fallback;
  }

  if (!user) return <main className="student-page"><h1>{t("Platform operations")}</h1>{error && <p className="notice notice-error">{translateMessage(error)}</p>}</main>;

  return (
    <main className="student-page">
      <header className="student-header">
        <p className="eyebrow">EMS</p>
        <h1>{t("Platform operations")}</h1>
        <p>Institution approval, subscription plans, entitlement state and support operations.</p>
      </header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      {notice && <p className="notice" role="status">{translateMessage(notice)}</p>}
      {report && (
        <div className="student-grid" aria-label="System report">
          <section className="student-card">
            <h2>Institutions</h2>
            <p><strong>{report.institutions.total}</strong> total · {report.institutions.active} active · {report.institutions.pending} pending</p>
          </section>
          <section className="student-card">
            <h2>Subscriptions</h2>
            <p><strong>{report.subscriptions.total}</strong> total · {report.subscriptions.active} active · {report.subscriptions.expired} expired · {report.subscriptions.read_only} read-only</p>
          </section>
          <section className="student-card">
            <h2>Users</h2>
            <p><strong>{report.users.active_memberships}</strong> memberships · {report.users.students} students · {report.users.employees} employees</p>
          </section>
          <section className="student-card">
            <h2>Support</h2>
            <p><strong>{report.support.open_tickets}</strong> open · {report.support.resolved_tickets} resolved</p>
          </section>
        </div>
      )}
      {settings.length > 0 && (
        <section className="student-card">
          <h2>Global settings</h2>
          <form className="form-grid" onSubmit={updateSettings}>
            <label>Platform name<input name="platform_name" required maxLength={120} defaultValue={settingValue("platform_name", "Education Management System")} /></label>
            <label>Support email<input name="support_email" type="email" maxLength={180} defaultValue={settingValue("support_email")} /></label>
            <label>Default trial days<input name="default_trial_days" type="number" min="0" max="365" required defaultValue={settingValue("default_trial_days", "14")} /></label>
            <label>Default grace days<input name="default_grace_days" type="number" min="0" max="365" required defaultValue={settingValue("default_grace_days", "7")} /></label>
            <button disabled={busy} type="submit">Save settings</button>
          </form>
        </section>
      )}
      <div className="student-grid">
        <section className="student-card">
          <h2>Subscription plan</h2>
          <form className="form-grid" onSubmit={createPlan}>
            <label>Code<input name="code" required pattern="[A-Za-z0-9_-]+" maxLength={40} /></label>
            <label>Name<input name="name" required maxLength={120} /></label>
            <label>Price (BDT minor units)<input name="price_minor" type="number" min="0" required /></label>
            <label>Billing period<select name="billing_period"><option value="monthly">Monthly</option><option value="annual">Annual</option></select></label>
            <label>Trial days<input name="trial_days" type="number" min="0" max="365" defaultValue="14" required /></label>
            <label>Grace days<input name="grace_days" type="number" min="0" max="365" defaultValue="7" required /></label>
            <button disabled={busy} type="submit">Create plan</button>
          </form>
        </section>
      </div>
      <section className="student-card">
        <h2>Institutions</h2>
        <div className="table-wrap"><table><thead><tr><th>Name</th><th>Status</th><th>Plan</th><th>Subscription</th><th>Actions</th></tr></thead>
          <tbody>{institutions.map((institution) => <tr key={institution.id}>
            <td>{institution.name}</td><td>{institution.status}</td><td>{institution.subscription?.plan ?? "-"}</td>
            <td>{institution.subscription?.status ?? "-"}{institution.subscription?.read_only ? " / read-only" : ""}</td>
            <td>
              {institution.status === "pending" && <button disabled={busy} type="button" onClick={() => void approve(institution.id)}>Approve</button>}
              {institution.status === "active" && <button disabled={busy} type="button" onClick={() => void setSubscription(institution.id, "active")}>Activate</button>}
              {institution.status === "active" && <button disabled={busy} type="button" onClick={() => void setSubscription(institution.id, "expired")}>Expire / read-only</button>}
            </td>
          </tr>)}</tbody></table></div>
      </section>
      <section className="student-card">
        <h2>Support tickets</h2>
        <div className="table-wrap"><table><thead><tr><th>Subject</th><th>Category</th><th>Priority</th><th>Status</th></tr></thead>
          <tbody>{tickets.map((ticket) => <tr key={ticket.public_id}><td>{ticket.subject}</td><td>{ticket.category}</td><td>{ticket.priority}</td><td>{ticket.status}</td></tr>)}</tbody></table></div>
      </section>
    </main>
  );
}
