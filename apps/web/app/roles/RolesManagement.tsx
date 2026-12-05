"use client";

import { FormEvent, useEffect, useMemo, useState } from "react";
import { useLocale } from "../../lib/i18n";

interface Membership {
  status: string;
  institution: { id: string; name: string; status: string };
  roles: string[];
}
interface CurrentUser { name: string; email: string; memberships: Membership[] }
interface Permission { id: number; slug: string; name: string; description: string | null }
interface Role { id: string; name: string; slug: string; is_system: boolean; permissions: Permission[] }
interface Member { id: string; status: string; user: { id: string; name: string; email: string }; roles: Array<{ id: string; slug: string; name: string }> }
interface ApiEnvelope<T> { data: T }
interface Failure { message?: string; errors?: Record<string, string[]> }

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

export default function RolesManagement() {
  const { t, translateMessage } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [permissions, setPermissions] = useState<Permission[]>([]);
  const [roles, setRoles] = useState<Role[]>([]);
  const [members, setMembers] = useState<Member[]>([]);
  const [selected, setSelected] = useState<Role | null>(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  const activeMemberships = useMemo(
    () => (user?.memberships ?? []).filter((membership) => membership.status === "active" && membership.institution.status === "active"),
    [user],
  );
  const canManage = useMemo(
    () => activeMemberships.some((membership) => membership.institution.id === institutionId && membership.roles.includes("institution_admin")),
    [activeMemberships, institutionId],
  );

  useEffect(() => {
    void (async () => {
      try {
        const me = await requestJson<ApiEnvelope<CurrentUser>>("auth/me");
        setUser(me.data);
        const saved = window.localStorage.getItem("ems:selected-institution");
        const selectedMembership = me.data.memberships.find((membership) => membership.institution.id === saved)
          ?? me.data.memberships.find((membership) => membership.status === "active" && membership.institution.status === "active");
        if (selectedMembership) {
          setInstitutionId(selectedMembership.institution.id);
          window.localStorage.setItem("ems:selected-institution", selectedMembership.institution.id);
        }
      } catch (requestError) {
        setError(requestError instanceof Error ? requestError.message : "Account could not be loaded.");
      } finally {
        setLoading(false);
      }
    })();
  }, []);

  async function loadData(currentInstitutionId = institutionId) {
    if (!currentInstitutionId) return;
    setBusy(true);
    setError("");
    try {
      const [permissionResponse, roleResponse, memberResponse] = await Promise.all([
        requestJson<ApiEnvelope<Permission[]>>("institution/permissions", {}, currentInstitutionId),
        requestJson<ApiEnvelope<Role[]>>("institution/roles", {}, currentInstitutionId),
        requestJson<ApiEnvelope<Member[]>>("institution/members", {}, currentInstitutionId),
      ]);
      setPermissions(permissionResponse.data);
      setRoles(roleResponse.data);
      setMembers(memberResponse.data);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Role data could not be loaded.");
    } finally {
      setBusy(false);
    }
  }

  useEffect(() => {
    if (institutionId) void loadData(institutionId);
  }, [institutionId]);

  async function handleLogin(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    const form = new FormData(event.currentTarget);
    try {
      const response = await fetch("/api/auth/login", {
        method: "POST",
        headers: { Accept: "application/json", "Content-Type": "application/json" },
        body: JSON.stringify({ email: form.get("email"), password: form.get("password"), device_name: "next-roles" }),
      });
      const payload = await response.json();
      if (!response.ok) throw new Error(payload.message ?? "Sign-in failed.");
      const me = await requestJson<ApiEnvelope<CurrentUser>>("auth/me");
      setUser(me.data);
      const membership = me.data.memberships.find((item) => item.status === "active" && item.institution.status === "active");
      if (membership) {
        setInstitutionId(membership.institution.id);
        window.localStorage.setItem("ems:selected-institution", membership.institution.id);
      }
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Sign-in failed.");
    } finally {
      setBusy(false);
    }
  }

  async function saveRole(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    const form = new FormData(event.currentTarget);
    const permissionIds = permissions
      .filter((permission) => form.get(`permission-${permission.id}`) === "on")
      .map((permission) => permission.id);
    try {
      if (selected) {
        await requestJson<ApiEnvelope<Role>>(`institution/roles/${selected.id}`, {
          method: "PATCH",
          body: JSON.stringify({ name: form.get("name"), permissions: permissionIds }),
        }, institutionId);
        setNotice(t("Role updated."));
      } else {
        await requestJson<ApiEnvelope<Role>>("institution/roles", {
          method: "POST",
          body: JSON.stringify({ name: form.get("name"), permissions: permissionIds }),
        }, institutionId);
        setNotice(t("Role created."));
      }
      event.currentTarget.reset();
      setSelected(null);
      await loadData();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Role could not be saved.");
    } finally {
      setBusy(false);
    }
  }

  async function deleteRole(role: Role) {
    if (!window.confirm(t("Delete this role?"))) return;
    setBusy(true);
    setError("");
    try {
      await requestJson<ApiEnvelope<null>>(`institution/roles/${role.id}`, { method: "DELETE" }, institutionId);
      setNotice(t("Role deleted."));
      setSelected(null);
      await loadData();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Role could not be deleted.");
    } finally {
      setBusy(false);
    }
  }

  async function assignRole(member: Member, roleId: string) {
    if (!roleId) return;
    setBusy(true);
    setError("");
    try {
      await requestJson<ApiEnvelope<unknown>>(`institution/members/${member.id}/roles`, {
        method: "POST",
        body: JSON.stringify({ role_public_id: roleId }),
      }, institutionId);
      setNotice(t("Member role assigned."));
      await loadData();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Role could not be assigned.");
    } finally {
      setBusy(false);
    }
  }

  if (loading) return <main className="student-page"><p role="status">{t("Loading EMS account…")}</p></main>;
  if (!user) return (
    <main className="student-page student-login">
      <header className="student-header"><p className="eyebrow">{t("Education Management System")}</p><h1>{t("Roles and permissions")}</h1></header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      <form className="student-card form-grid" onSubmit={handleLogin}>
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
        <h1>{t("Roles and permissions")}</h1>
        {activeMemberships.length > 1 && (
          <label>{t("Institution")}<select value={institutionId} onChange={(event) => setInstitutionId(event.target.value)}>{activeMemberships.map((membership) => <option key={membership.institution.id} value={membership.institution.id}>{membership.institution.name}</option>)}</select></label>
        )}
      </header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      {notice && <p className="notice" role="status">{translateMessage(notice)}</p>}
      {!canManage ? (
        <section className="student-card"><p>{t("Administrative screens are hidden for this role. The API independently enforces all permissions.")}</p></section>
      ) : (
        <>
          <section className="student-card">
            <h2>{selected ? t("Edit role") : t("Create role")}</h2>
            <form className="form-grid" onSubmit={saveRole}>
              <label className="field-wide">{t("Role name")}<input name="name" defaultValue={selected?.name ?? ""} required /></label>
              <fieldset className="field-wide">
                <legend>{t("Permissions")}</legend>
                <div className="form-grid">
                  {permissions.map((permission) => (
                    <label key={permission.id}><input name={`permission-${permission.id}`} type="checkbox" defaultChecked={selected?.permissions.some((item) => item.id === permission.id) ?? false} /> {permission.name}</label>
                  ))}
                </div>
              </fieldset>
              <div className="field-wide inline-actions">
                <button disabled={busy} type="submit">{selected ? t("Save role") : t("Create role")}</button>
                {selected && <button className="button-secondary" type="button" onClick={() => setSelected(null)}>{t("Cancel")}</button>}
              </div>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Institution roles")}</h2>
            <div className="student-table-wrap">
              <table className="student-table">
                <thead><tr><th>{t("Role")}</th><th>{t("Type")}</th><th>{t("Permissions")}</th><th>{t("Action")}</th></tr></thead>
                <tbody>
                  {roles.map((role) => (
                    <tr key={role.id}>
                      <td>{role.name}</td>
                      <td>{role.is_system ? t("Built-in") : t("Custom")}</td>
                      <td>{role.permissions.length}</td>
                      <td>{role.is_system ? "—" : <><button className="link-button" type="button" onClick={() => setSelected(role)}>{t("Edit")}</button>{" "}<button className="link-button" type="button" onClick={() => void deleteRole(role)}>{t("Delete")}</button></>}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </section>
          <section className="student-card">
            <h2>{t("Member role assignment")}</h2>
            <div className="student-table-wrap">
              <table className="student-table">
                <thead><tr><th>{t("Member")}</th><th>{t("Email")}</th><th>{t("Current roles")}</th><th>{t("Assign role")}</th></tr></thead>
                <tbody>
                  {members.map((member) => (
                    <tr key={member.id}>
                      <td>{member.user.name}</td>
                      <td>{member.user.email}</td>
                      <td>{member.roles.map((role) => role.name).join(", ")}</td>
                      <td><select defaultValue="" onChange={(event) => void assignRole(member, event.target.value)}><option value="">—</option>{roles.map((role) => <option key={role.id} value={role.id}>{role.name}</option>)}</select></td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </section>
        </>
      )}
    </main>
  );
}
