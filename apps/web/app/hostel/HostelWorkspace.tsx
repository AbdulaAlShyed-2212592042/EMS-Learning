"use client";

import { FormEvent, useEffect, useMemo, useState } from "react";
import { useLocale } from "../../lib/i18n";

interface Membership { status: string; institution: { id: string; name: string; status: string }; roles: string[] }
interface CurrentUser { name: string; memberships: Membership[] }
interface Envelope<T> { data: T }
interface Hostel { public_id: string; name: string; address: string | null; gender: string; status: string; room_count: number }
interface Room { public_id: string; hostel_name: string; room_number: string; bed_capacity: number; occupied_beds: number; available_beds: number; status: string }
interface Student { public_id: string; student_number: string; full_name: string }
interface Allocation { public_id: string; student_number: string; student_name: string; hostel_name: string; room_number: string; starts_on: string; ends_on: string | null; status: string }
interface Fee { public_id: string; name: string; amount_minor: number; billing_period: string; currency: string; status: string }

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
  if (!response.ok) throw new Error((payload as { message?: string }).message ?? `Request failed (${response.status}).`);
  return payload as T;
}

export default function HostelWorkspace() {
  const { t, translateMessage } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [hostels, setHostels] = useState<Hostel[]>([]);
  const [rooms, setRooms] = useState<Room[]>([]);
  const [students, setStudents] = useState<Student[]>([]);
  const [allocations, setAllocations] = useState<Allocation[]>([]);
  const [fees, setFees] = useState<Fee[]>([]);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  const memberships = useMemo(() => (user?.memberships ?? []).filter((item) => item.status === "active" && item.institution.status === "active"), [user]);
  const roles = memberships.find((item) => item.institution.id === institutionId)?.roles ?? [];
  const canManage = roles.some((role) => ["institution_admin", "hostel_manager"].includes(role));
  const canRead = canManage || roles.includes("accountant");

  useEffect(() => {
    void (async () => {
      try {
        const me = await requestJson<Envelope<CurrentUser>>("auth/me");
        setUser(me.data);
        const saved = window.localStorage.getItem("ems:selected-institution");
        const chosen = me.data.memberships.find((item) => item.institution.id === saved)
          ?? me.data.memberships.find((item) => item.status === "active" && item.institution.status === "active");
        if (chosen) setInstitutionId(chosen.institution.id);
      } catch (requestError) {
        setError(requestError instanceof Error ? requestError.message : "Account could not be loaded.");
      } finally {
        setLoading(false);
      }
    })();
  }, []);

  async function loadHostel(selected = institutionId) {
    if (!selected) return;
    setBusy(true);
    setError("");
    try {
      const [hostelResponse, roomResponse, studentResponse, allocationResponse, feeResponse] = await Promise.all([
        requestJson<Envelope<Hostel[]>>("hostels", {}, selected),
        requestJson<Envelope<Room[]>>("hostel/rooms", {}, selected),
        requestJson<Envelope<Student[]>>("hostel/students", {}, selected),
        requestJson<Envelope<Allocation[]>>("hostel/allocations", {}, selected),
        requestJson<Envelope<Fee[]>>("hostel/fees", {}, selected),
      ]);
      setHostels(hostelResponse.data);
      setRooms(roomResponse.data);
      setStudents(studentResponse.data);
      setAllocations(allocationResponse.data);
      setFees(feeResponse.data);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Hostel records could not be loaded.");
    } finally {
      setBusy(false);
    }
  }

  useEffect(() => {
    if (institutionId) void loadHostel(institutionId);
  }, [institutionId]);

  async function submit(event: FormEvent<HTMLFormElement>, path: string, values: Record<string, unknown>, success: string) {
    event.preventDefault();
    setBusy(true);
    setError("");
    try {
      await requestJson<Envelope<unknown>>(path, { method: "POST", body: JSON.stringify(values) }, institutionId);
      event.currentTarget.reset();
      setNotice(success);
      await loadHostel();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Hostel record could not be saved.");
    } finally {
      setBusy(false);
    }
  }

  if (loading) return <main className="student-page"><p role="status">{t("Loading EMS account…")}</p></main>;
  if (!user) return <main className="student-page"><h1>{t("Hostel management")}</h1><p>{t("Please sign in from the web workspace.")}</p></main>;

  return (
    <main className="student-page">
      <header className="student-header">
        <p className="eyebrow">{t("Education Management System")}</p>
        <h1>{t("Hostel management")}</h1>
        <p>{t("Manage hostels, rooms, student bed allocations and hostel fees.")}</p>
      </header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      {notice && <p className="notice" role="status">{translateMessage(notice)}</p>}
      {!canRead && <p className="notice">{t("Hostel access is restricted to institution administrators, accountants and hostel managers.")}</p>}
      {canManage && (
        <div className="student-grid">
          <section className="student-card">
            <h2>{t("Add hostel")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submit(event, "hostels", { name: form.get("name"), address: form.get("address") || null, gender: form.get("gender") }, t("Hostel added."));
            }}>
              <label>{t("Name")}<input name="name" required maxLength={120} /></label>
              <label>{t("Address")}<input name="address" maxLength={500} /></label>
              <label>{t("Gender")}<select name="gender" required><option value="mixed">{t("Mixed")}</option><option value="male">{t("Male")}</option><option value="female">{t("Female")}</option></select></label>
              <button disabled={busy} type="submit">{t("Add hostel")}</button>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Add room")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submit(event, "hostel/rooms", { hostel_public_id: form.get("hostel_public_id"), room_number: form.get("room_number"), bed_capacity: Number(form.get("bed_capacity")) }, t("Room added."));
            }}>
              <label>{t("Hostel")}<select name="hostel_public_id" required>{hostels.map((hostel) => <option key={hostel.public_id} value={hostel.public_id}>{hostel.name}</option>)}</select></label>
              <label>{t("Room number")}<input name="room_number" required maxLength={40} /></label>
              <label>{t("Bed capacity")}<input name="bed_capacity" type="number" min="1" max="100" required /></label>
              <button disabled={busy || hostels.length === 0} type="submit">{t("Add room")}</button>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Allocate bed")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submit(event, "hostel/allocations", {
                hostel_public_id: form.get("hostel_public_id"), room_public_id: form.get("room_public_id"),
                student_public_id: form.get("student_public_id"), starts_on: form.get("starts_on"), ends_on: form.get("ends_on") || null,
              }, t("Student allocated."));
            }}>
              <label>{t("Hostel")}<select name="hostel_public_id" required>{hostels.map((hostel) => <option key={hostel.public_id} value={hostel.public_id}>{hostel.name}</option>)}</select></label>
              <label>{t("Room")}<select name="room_public_id" required>{rooms.filter((room) => room.available_beds > 0).map((room) => <option key={room.public_id} value={room.public_id}>{room.hostel_name} - {room.room_number}</option>)}</select></label>
              <label>{t("Student")}<select name="student_public_id" required>{students.map((student) => <option key={student.public_id} value={student.public_id}>{student.full_name} ({student.student_number})</option>)}</select></label>
              <label>{t("Start date")}<input name="starts_on" type="date" required /></label>
              <label>{t("End date")}<input name="ends_on" type="date" /></label>
              <button disabled={busy} type="submit">{t("Allocate")}</button>
            </form>
          </section>
        </div>
      )}
      {canRead && (
        <section className="student-card">
          <h2>{t("Hostels and rooms")}</h2>
          <div className="table-wrap"><table><thead><tr><th>{t("Hostel")}</th><th>{t("Room")}</th><th>{t("Beds")}</th><th>{t("Occupied")}</th><th>{t("Available")}</th><th>{t("Status")}</th></tr></thead>
          <tbody>{rooms.map((room) => <tr key={room.public_id}><td>{room.hostel_name}</td><td>{room.room_number}</td><td>{room.bed_capacity}</td><td>{room.occupied_beds}</td><td>{room.available_beds}</td><td>{room.status}</td></tr>)}</tbody></table></div>
        </section>
      )}
      {canRead && allocations.length > 0 && (
        <section className="student-card">
          <h2>{t("Allocations")}</h2>
          <div className="table-wrap"><table><thead><tr><th>{t("Student")}</th><th>{t("Hostel")}</th><th>{t("Room")}</th><th>{t("Start")}</th><th>{t("Status")}</th></tr></thead>
          <tbody>{allocations.map((allocation) => <tr key={allocation.public_id}><td>{allocation.student_name}</td><td>{allocation.hostel_name}</td><td>{allocation.room_number}</td><td>{allocation.starts_on}</td><td>{allocation.status}</td></tr>)}</tbody></table></div>
        </section>
      )}
    </main>
  );
}
