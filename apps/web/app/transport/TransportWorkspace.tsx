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
interface Vehicle {
  public_id: string; registration_number: string; description: string | null; capacity: number; status: string;
}
interface Driver {
  public_id: string; full_name: string; phone: string | null; license_number: string; license_expires_on: string; status: string;
}
interface Stop { public_id: string; stop_order: number; name: string; address: string | null }
interface Route {
  public_id: string; name: string; status: string; vehicle: Vehicle; driver: Driver; stops: Stop[];
}
interface Student { public_id: string; student_number: string; full_name: string }
interface StudentAssignment {
  public_id: string; student_number: string; student_name: string; route_name: string; stop_name: string; starts_on: string; status: string;
}
interface Fee { public_id: string; name: string; amount_minor: number; billing_period: string; currency: string; status: string }
interface FeeAssignment {
  public_id: string; student_number: string; student_name: string; fee_name: string; amount_minor: number;
  billing_period: string; currency: string; invoice_linked: boolean;
}

async function requestJson<T>(path: string, options: RequestInit = {}, institutionId = ""): Promise<T> {
  const response = await fetch(`/api/ems/${path}`, {
    ...options,
    headers: {
      Accept: "application/json",
      ...(options.body instanceof FormData ? {} : { "Content-Type": "application/json" }),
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

export default function TransportWorkspace() {
  const { t, translateMessage, formatDate } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [vehicles, setVehicles] = useState<Vehicle[]>([]);
  const [drivers, setDrivers] = useState<Driver[]>([]);
  const [routes, setRoutes] = useState<Route[]>([]);
  const [students, setStudents] = useState<Student[]>([]);
  const [assignments, setAssignments] = useState<StudentAssignment[]>([]);
  const [fees, setFees] = useState<Fee[]>([]);
  const [feeAssignments, setFeeAssignments] = useState<FeeAssignment[]>([]);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [selectedRouteId, setSelectedRouteId] = useState("");

  const memberships = useMemo(
    () => (user?.memberships ?? []).filter((item) => item.status === "active" && item.institution.status === "active"),
    [user],
  );
  const currentRoles = memberships.find((item) => item.institution.id === institutionId)?.roles ?? [];
  const canManage = currentRoles.some((role) => ["institution_admin", "transport_coordinator"].includes(role));
  const canRead = canManage || currentRoles.includes("accountant");
  const activeRoutes = routes.filter((route) => route.status === "active");

  useEffect(() => {
    void (async () => {
      try {
        const me = await requestJson<Envelope<CurrentUser>>("auth/me");
        setUser(me.data);
        const saved = window.localStorage.getItem("ems:selected-institution");
        const chosen = me.data.memberships.find((item) => item.institution.id === saved)
          ?? me.data.memberships.find((item) => item.status === "active" && item.institution.status === "active");
        if (chosen) {
          setInstitutionId(chosen.institution.id);
          window.localStorage.setItem("ems:selected-institution", chosen.institution.id);
        }
      } catch (requestError) {
        setError(requestError instanceof Error ? requestError.message : "Account could not be loaded.");
      } finally {
        setLoading(false);
      }
    })();
  }, []);

  async function loadTransport(selectedInstitution = institutionId) {
    if (!selectedInstitution) return;
    setBusy(true);
    setError("");
    try {
      const [vehicleResponse, driverResponse, routeResponse, studentResponse, assignmentResponse, feeResponse, feeAssignmentResponse] = await Promise.all([
        requestJson<Envelope<Vehicle[]>>("transport/vehicles", {}, selectedInstitution),
        requestJson<Envelope<Driver[]>>("transport/drivers", {}, selectedInstitution),
        requestJson<Envelope<Route[]>>("transport/routes", {}, selectedInstitution),
        requestJson<Envelope<Student[]>>("transport/students", {}, selectedInstitution),
        requestJson<Envelope<StudentAssignment[]>>("transport/assignments", {}, selectedInstitution),
        requestJson<Envelope<Fee[]>>("transport/fees", {}, selectedInstitution),
        requestJson<Envelope<FeeAssignment[]>>("transport/fee-assignments", {}, selectedInstitution),
      ]);
      setVehicles(vehicleResponse.data);
      setDrivers(driverResponse.data);
      setRoutes(routeResponse.data);
      setStudents(studentResponse.data);
      setAssignments(assignmentResponse.data);
      setFees(feeResponse.data);
      setFeeAssignments(feeAssignmentResponse.data);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Transport records could not be loaded.");
    } finally {
      setBusy(false);
    }
  }

  useEffect(() => {
    if (institutionId) void loadTransport(institutionId);
  }, [institutionId]);

  async function signIn(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    const form = new FormData(event.currentTarget);
    try {
      const response = await fetch("/api/auth/login", {
        method: "POST",
        headers: { Accept: "application/json", "Content-Type": "application/json" },
        body: JSON.stringify({ email: form.get("email"), password: form.get("password"), device_name: "next-transport" }),
      });
      const payload = await response.json();
      if (!response.ok) throw new Error(payload.message ?? "Sign-in failed.");
      const me = await requestJson<Envelope<CurrentUser>>("auth/me");
      setUser(me.data);
      const chosen = me.data.memberships.find((item) => item.status === "active" && item.institution.status === "active");
      if (chosen) {
        setInstitutionId(chosen.institution.id);
        window.localStorage.setItem("ems:selected-institution", chosen.institution.id);
      }
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Sign-in failed.");
    } finally {
      setBusy(false);
    }
  }

  async function submit(
    event: FormEvent<HTMLFormElement>,
    path: string,
    successMessage: string,
    values: Record<string, unknown>,
  ) {
    event.preventDefault();
    setBusy(true);
    setError("");
    const form = event.currentTarget;
    try {
      await requestJson<Envelope<unknown>>(path, { method: "POST", body: JSON.stringify(values) }, institutionId);
      form.reset();
      setNotice(successMessage);
      await loadTransport();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Transport record could not be saved.");
    } finally {
      setBusy(false);
    }
  }

  if (loading) return <main className="student-page"><p role="status">{t("Loading EMS account…")}</p></main>;
  if (!user) return (
    <main className="student-page student-login">
      <header className="student-header"><p className="eyebrow">{t("Education Management System")}</p><h1>{t("Transport management")}</h1></header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      <form className="student-card form-grid" onSubmit={signIn}>
        <label>{t("Email address")}<input name="email" required type="email" /></label>
        <label>{t("Password")}<input name="password" required type="password" /></label>
        <button disabled={busy} type="submit">{busy ? t("Signing in…") : t("Sign in")}</button>
      </form>
    </main>
  );

  return (
    <main className="student-page">
      <header className="student-header">
        <p className="eyebrow">{t("Education Management System")}</p>
        <h1>{t("Transport management")}</h1>
        <p>{t("Manage vehicles, licensed drivers, routes, student assignments and transport fee records.")}</p>
        {memberships.length > 1 && <label>{t("Institution")}<select value={institutionId} onChange={(event) => {
          setInstitutionId(event.target.value);
          window.localStorage.setItem("ems:selected-institution", event.target.value);
        }}>{memberships.map((item) => <option key={item.institution.id} value={item.institution.id}>{item.institution.name}</option>)}</select></label>}
      </header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      {notice && <p className="notice" role="status">{translateMessage(notice)}</p>}
      {!canRead && <p className="notice">{t("Transport access is restricted to institution administrators, accountants and transport coordinators.")}</p>}

      {canManage && (
        <div className="student-grid">
          <section className="student-card">
            <h2>{t("Add vehicle")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submit(event, "transport/vehicles", t("Vehicle added."), {
                registration_number: form.get("registration_number"), description: form.get("description") || null,
                capacity: Number(form.get("capacity")),
              });
            }}>
              <label>{t("Registration number")}<input name="registration_number" required maxLength={80} /></label>
              <label>{t("Description")}<input name="description" maxLength={160} /></label>
              <label>{t("Capacity")}<input name="capacity" type="number" min="1" max="1000" required /></label>
              <button disabled={busy} type="submit">{t("Save vehicle")}</button>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Register driver")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submit(event, "transport/drivers", t("Driver added."), {
                full_name: form.get("full_name"), phone: form.get("phone") || null,
                license_number: form.get("license_number"), license_expires_on: form.get("license_expires_on"),
              });
            }}>
              <label>{t("Full name")}<input name="full_name" required maxLength={180} /></label>
              <label>{t("Phone")}<input name="phone" maxLength={40} /></label>
              <label>{t("License number")}<input name="license_number" required maxLength={100} /></label>
              <label>{t("License expires on")}<input name="license_expires_on" type="date" min={new Date().toISOString().slice(0, 10)} required /></label>
              <button disabled={busy} type="submit">{t("Save driver")}</button>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Create route")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              const stops = String(form.get("stops") ?? "").split(/\r?\n/).map((name) => name.trim()).filter(Boolean).map((name) => ({ name }));
              void submit(event, "transport/routes", t("Route added."), {
                name: form.get("name"), vehicle_public_id: form.get("vehicle_public_id"),
                driver_public_id: form.get("driver_public_id"), stops,
              });
            }}>
              <label>{t("Route name")}<input name="name" required maxLength={120} /></label>
              <label>{t("Vehicle")}<select name="vehicle_public_id" required><option value="">{t("Select vehicle")}</option>{vehicles.filter((vehicle) => vehicle.status === "active").map((vehicle) => <option key={vehicle.public_id} value={vehicle.public_id}>{vehicle.registration_number} · {t("Capacity")} {vehicle.capacity}</option>)}</select></label>
              <label>{t("Driver")}<select name="driver_public_id" required><option value="">{t("Select driver")}</option>{drivers.filter((driver) => driver.status === "active" && driver.license_expires_on >= new Date().toISOString().slice(0, 10)).map((driver) => <option key={driver.public_id} value={driver.public_id}>{driver.full_name} · {driver.license_number}</option>)}</select></label>
              <label>{t("Stops in travel order")}<textarea name="stops" required rows={4} placeholder={t("Enter one unique stop name per line")} /></label>
              <button disabled={busy || vehicles.length === 0 || drivers.length === 0} type="submit">{t("Save route")}</button>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Assign student to route")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              const route = routes.find((item) => item.public_id === form.get("route_public_id"));
              const stopPublicId = String(form.get("stop_public_id") ?? "");
              if (!route?.stops.some((stop) => stop.public_id === stopPublicId)) {
                setError(t("Select a stop on the selected route."));
                return;
              }
              void submit(event, "transport/assignments", t("Student route assignment saved."), {
                student_public_id: form.get("student_public_id"), route_public_id: form.get("route_public_id"),
                stop_public_id: stopPublicId, starts_on: form.get("starts_on"),
              });
            }}>
              <label>{t("Student")}<select name="student_public_id" required><option value="">{t("Select student")}</option>{students.map((student) => <option key={student.public_id} value={student.public_id}>{student.student_number} · {student.full_name}</option>)}</select></label>
              <label>{t("Route")}<select name="route_public_id" value={selectedRouteId} onChange={(event) => setSelectedRouteId(event.target.value)} required><option value="">{t("Select route")}</option>{activeRoutes.map((route) => <option key={route.public_id} value={route.public_id}>{route.name}</option>)}</select></label>
              <label>{t("Stop")}<select name="stop_public_id" required><option value="">{t("Select stop")}</option>{activeRoutes.find((route) => route.public_id === selectedRouteId)?.stops.map((stop) => <option key={stop.public_id} value={stop.public_id}>{stop.stop_order}. {stop.name}</option>)}</select></label>
              <label>{t("Starts on")}<input name="starts_on" type="date" defaultValue={new Date().toISOString().slice(0, 10)} required /></label>
              <button disabled={busy || students.length === 0 || activeRoutes.length === 0} type="submit">{t("Assign student")}</button>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Configure transport fee")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submit(event, "transport/fees", t("Transport fee configured."), {
                name: form.get("name"), amount_minor: Number(form.get("amount_minor")), billing_period: form.get("billing_period"),
              });
            }}>
              <label>{t("Fee name")}<input name="name" required maxLength={120} /></label>
              <label>{t("Amount in poisha")}<input name="amount_minor" type="number" min="1" required /></label>
              <label>{t("Billing frequency")}<select name="billing_period"><option value="monthly">{t("Monthly")}</option><option value="termly">{t("Termly")}</option><option value="annual">{t("Annual")}</option><option value="one_time">{t("One time")}</option></select></label>
              <button disabled={busy} type="submit">{t("Save transport fee")}</button>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Assign transport fee")}</h2>
            <p>{t("Fee assignments are configuration records only; they do not create invoices or record payments.")}</p>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submit(event, "transport/fee-assignments", t("Transport fee assigned."), {
                student_public_id: form.get("student_public_id"), fee_public_id: form.get("fee_public_id"),
              });
            }}>
              <label>{t("Student")}<select name="student_public_id" required><option value="">{t("Select student")}</option>{students.map((student) => <option key={student.public_id} value={student.public_id}>{student.student_number} · {student.full_name}</option>)}</select></label>
              <label>{t("Transport fee")}<select name="fee_public_id" required><option value="">{t("Select fee")}</option>{fees.filter((fee) => fee.status === "active").map((fee) => <option key={fee.public_id} value={fee.public_id}>{fee.name} · {fee.amount_minor} {t("poisha")}</option>)}</select></label>
              <button disabled={busy || students.length === 0 || fees.length === 0} type="submit">{t("Assign fee")}</button>
            </form>
          </section>
        </div>
      )}

      {canRead && (
        <>
          <section className="student-card">
            <div className="section-heading"><h2>{t("Vehicles and drivers")}</h2><button disabled={busy} onClick={() => void loadTransport()} type="button">{t("Refresh")}</button></div>
            <div className="student-grid">
              <div><h3>{t("Vehicles")}</h3>{vehicles.length === 0 ? <p>{t("No vehicles configured.")}</p> : <div className="table-scroll"><table><thead><tr><th>{t("Registration number")}</th><th>{t("Capacity")}</th><th>{t("Status")}</th></tr></thead><tbody>{vehicles.map((vehicle) => <tr key={vehicle.public_id}><td>{vehicle.registration_number}</td><td>{vehicle.capacity}</td><td>{t(vehicle.status === "active" ? "Active" : "Inactive")}</td></tr>)}</tbody></table></div>}</div>
              <div><h3>{t("Drivers")}</h3>{drivers.length === 0 ? <p>{t("No drivers configured.")}</p> : <div className="table-scroll"><table><thead><tr><th>{t("Driver")}</th><th>{t("License number")}</th><th>{t("License expires on")}</th><th>{t("Status")}</th></tr></thead><tbody>{drivers.map((driver) => <tr key={driver.public_id}><td>{driver.full_name}</td><td>{driver.license_number}</td><td>{formatDate(driver.license_expires_on)}</td><td>{t(driver.status === "active" ? "Active" : "Inactive")}</td></tr>)}</tbody></table></div>}</div>
            </div>
          </section>
          <section className="student-card"><h2>{t("Routes and ordered stops")}</h2>{routes.length === 0 ? <p>{t("No routes configured.")}</p> : routes.map((route) => <article key={route.public_id}><h3>{route.name} · {route.vehicle.registration_number}</h3><p>{t("Driver")}: {route.driver.full_name} · {t("Capacity")}: {route.vehicle.capacity} · {t("Status")}: {t(route.status === "active" ? "Active" : "Inactive")}</p><ol>{route.stops.map((stop) => <li key={stop.public_id}>{stop.name}{stop.address ? ` — ${stop.address}` : ""}</li>)}</ol></article>)}</section>
          <section className="student-card"><h2>{t("Student route assignments")}</h2>{assignments.length === 0 ? <p>{t("No student route assignments.")}</p> : <div className="table-scroll"><table><thead><tr><th>{t("Student")}</th><th>{t("Route")}</th><th>{t("Stop")}</th><th>{t("Starts on")}</th><th>{t("Status")}</th></tr></thead><tbody>{assignments.map((item) => <tr key={item.public_id}><td>{item.student_number} · {item.student_name}</td><td>{item.route_name}</td><td>{item.stop_name}</td><td>{formatDate(item.starts_on)}</td><td>{t(item.status === "active" ? "Active" : "Inactive")}</td></tr>)}</tbody></table></div>}</section>
          <section className="student-card"><h2>{t("Transport fee records")}</h2><p>{t("Configured fee values are separate from invoices and payments.")}</p>{fees.length === 0 ? <p>{t("No transport fees configured.")}</p> : <div className="table-scroll"><table><thead><tr><th>{t("Fee name")}</th><th>{t("Amount in poisha")}</th><th>{t("Billing frequency")}</th><th>{t("Status")}</th></tr></thead><tbody>{fees.map((fee) => <tr key={fee.public_id}><td>{fee.name}</td><td>{fee.amount_minor} {t("poisha")}</td><td>{t(fee.billing_period === "one_time" ? "One time" : fee.billing_period === "termly" ? "Termly" : fee.billing_period === "annual" ? "Annual" : "Monthly")}</td><td>{t(fee.status === "active" ? "Active" : "Inactive")}</td></tr>)}</tbody></table></div>}</section>
          <section className="student-card"><h2>{t("Assigned transport fees")}</h2>{feeAssignments.length === 0 ? <p>{t("No transport fees assigned.")}</p> : <div className="table-scroll"><table><thead><tr><th>{t("Student")}</th><th>{t("Fee")}</th><th>{t("Amount in poisha")}</th><th>{t("Invoice linkage")}</th></tr></thead><tbody>{feeAssignments.map((item) => <tr key={item.public_id}><td>{item.student_number} · {item.student_name}</td><td>{item.fee_name} · {t(item.billing_period === "one_time" ? "One time" : item.billing_period === "termly" ? "Termly" : item.billing_period === "annual" ? "Annual" : "Monthly")}</td><td>{item.amount_minor} {t("poisha")}</td><td>{item.invoice_linked ? t("Linked") : t("Not linked")}</td></tr>)}</tbody></table></div>}</section>
        </>
      )}
    </main>
  );
}
