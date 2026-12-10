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
interface Supplier {
  public_id: string; name: string; contact_name: string | null; email: string | null;
  phone: string | null; status: string;
}
interface Category { public_id: string; name: string; description: string | null }
interface Item {
  public_id: string; name: string; sku: string | null; item_type: string; unit: string;
  quantity_on_hand: number; reorder_level: number; unit_cost_minor: number; status: string;
  category: { public_id: string; name: string };
  preferred_supplier: { public_id: string; name: string } | null;
}
interface Purchase {
  public_id: string; purchased_on: string; reference: string | null; reversed: boolean;
  supplier: { public_id: string; name: string } | null;
  lines: Array<{ public_id: string; item_name: string; quantity: number; unit_cost_minor: number }>;
}
interface Movement {
  public_id: string; item_public_id: string; item_name: string; movement_type: string;
  quantity_delta: number; unit_cost_minor: number | null; reason: string | null;
  occurred_at: string; reversal_of_public_id: string | null;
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

export default function InventoryWorkspace() {
  const { t, translateMessage, formatDate, formatNumber } = useLocale();
  const [user, setUser] = useState<CurrentUser | null>(null);
  const [institutionId, setInstitutionId] = useState("");
  const [suppliers, setSuppliers] = useState<Supplier[]>([]);
  const [categories, setCategories] = useState<Category[]>([]);
  const [items, setItems] = useState<Item[]>([]);
  const [purchases, setPurchases] = useState<Purchase[]>([]);
  const [movements, setMovements] = useState<Movement[]>([]);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const memberships = useMemo(
    () => (user?.memberships ?? []).filter((item) => item.status === "active" && item.institution.status === "active"),
    [user],
  );
  const currentRoles = memberships.find((item) => item.institution.id === institutionId)?.roles ?? [];
  const canManage = currentRoles.some((role) => ["institution_admin", "inventory_manager"].includes(role));
  const canRead = canManage || currentRoles.includes("accountant");

  async function loadInventory(selectedInstitution = institutionId) {
    if (!selectedInstitution) return;
    setBusy(true);
    setError("");
    try {
      const [supplierResponse, categoryResponse, itemResponse, purchaseResponse, movementResponse] = await Promise.all([
        requestJson<Envelope<Supplier[]>>("inventory/suppliers", {}, selectedInstitution),
        requestJson<Envelope<Category[]>>("inventory/categories", {}, selectedInstitution),
        requestJson<Envelope<Item[]>>("inventory/items", {}, selectedInstitution),
        requestJson<Envelope<Purchase[]>>("inventory/purchases", {}, selectedInstitution),
        requestJson<Envelope<Movement[]>>("inventory/movements", {}, selectedInstitution),
      ]);
      setSuppliers(supplierResponse.data);
      setCategories(categoryResponse.data);
      setItems(itemResponse.data);
      setPurchases(purchaseResponse.data);
      setMovements(movementResponse.data);
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Inventory records could not be loaded.");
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

  useEffect(() => {
    if (institutionId) void loadInventory(institutionId);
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
        body: JSON.stringify({ email: form.get("email"), password: form.get("password"), device_name: "next-inventory" }),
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
      await loadInventory();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Inventory record could not be saved.");
    } finally {
      setBusy(false);
    }
  }

  async function reverseMovement(movement: Movement) {
    const reason = window.prompt(t("Reason for reversal"));
    if (!reason?.trim()) return;
    setBusy(true);
    setError("");
    try {
      await requestJson<Envelope<Movement>>(`inventory/movements/${movement.public_id}/reverse`, {
        method: "POST", body: JSON.stringify({ reason }),
      }, institutionId);
      setNotice(t("Stock movement reversed."));
      await loadInventory();
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : "Stock movement could not be reversed.");
    } finally {
      setBusy(false);
    }
  }

  if (loading) return <main className="student-page"><p role="status">{t("Loading EMS account…")}</p></main>;
  if (!user) return (
    <main className="student-page student-login">
      <header className="student-header"><p className="eyebrow">{t("Education Management System")}</p><h1>{t("Inventory management")}</h1></header>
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
        <h1>{t("Inventory management")}</h1>
        <p>{t("Manage tenant stock, supplies, furniture and assets with an auditable movement history.")}</p>
        {memberships.length > 1 && <label>{t("Institution")}<select value={institutionId} onChange={(event) => {
          setInstitutionId(event.target.value);
          window.localStorage.setItem("ems:selected-institution", event.target.value);
        }}>{memberships.map((item) => <option key={item.institution.id} value={item.institution.id}>{item.institution.name}</option>)}</select></label>}
      </header>
      {error && <p className="notice notice-error" role="alert">{translateMessage(error)}</p>}
      {notice && <p className="notice" role="status">{translateMessage(notice)}</p>}
      {!canRead && <p className="notice">{t("Inventory access requires an assigned inventory, accountant or institution administrator role.")}</p>}

      {canManage && (
        <div className="student-grid">
          <section className="student-card">
            <h2>{t("Add inventory category")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submit(event, "inventory/categories", t("Category added."), {
                name: form.get("name"), description: form.get("description") || null,
              });
            }}>
              <label>{t("Category name")}<input name="name" required maxLength={120} /></label>
              <label>{t("Description")}<input name="description" maxLength={500} /></label>
              <button disabled={busy} type="submit">{t("Save category")}</button>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Register supplier")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submit(event, "inventory/suppliers", t("Supplier registered."), {
                name: form.get("name"), contact_name: form.get("contact_name") || null,
                email: form.get("email") || null, phone: form.get("phone") || null,
              });
            }}>
              <label>{t("Supplier name")}<input name="name" required maxLength={180} /></label>
              <label>{t("Contact name")}<input name="contact_name" maxLength={180} /></label>
              <label>{t("Email address")}<input name="email" type="email" maxLength={254} /></label>
              <label>{t("Phone")}<input name="phone" maxLength={40} /></label>
              <button disabled={busy} type="submit">{t("Save supplier")}</button>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Add inventory item")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submit(event, "inventory/items", t("Inventory item added."), {
                name: form.get("name"), sku: form.get("sku") || null, category_public_id: form.get("category_public_id"),
                preferred_supplier_public_id: form.get("preferred_supplier_public_id") || null,
                item_type: form.get("item_type"), unit: form.get("unit") || "piece",
                reorder_level: Number(form.get("reorder_level") || 0), unit_cost_minor: Number(form.get("unit_cost_minor") || 0),
              });
            }}>
              <label>{t("Item name")}<input name="name" required maxLength={180} /></label>
              <label>{t("SKU")}<input name="sku" maxLength={80} /></label>
              <label>{t("Category")}<select name="category_public_id" required><option value="">{t("Select category")}</option>{categories.map((category) => <option key={category.public_id} value={category.public_id}>{category.name}</option>)}</select></label>
              <label>{t("Preferred supplier")}<select name="preferred_supplier_public_id"><option value="">{t("None")}</option>{suppliers.filter((supplier) => supplier.status === "active").map((supplier) => <option key={supplier.public_id} value={supplier.public_id}>{supplier.name}</option>)}</select></label>
              <label>{t("Item type")}<select name="item_type"><option value="stationery">{t("Stationery")}</option><option value="asset">{t("Asset")}</option><option value="furniture">{t("Furniture")}</option><option value="other">{t("Other")}</option></select></label>
              <label>{t("Unit")}<input name="unit" defaultValue="piece" maxLength={30} /></label>
              <label>{t("Reorder level")}<input name="reorder_level" type="number" min="0" defaultValue="0" /></label>
              <label>{t("Unit cost (minor units)")}<input name="unit_cost_minor" type="number" min="0" defaultValue="0" /></label>
              <button disabled={busy || categories.length === 0} type="submit">{t("Save item")}</button>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Record purchase / stock received")}</h2>
            <p>{t("Purchases increase stock and do not post to the financial ledger.")}</p>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submit(event, "inventory/purchases", t("Purchase recorded; stock received."), {
                supplier_public_id: form.get("supplier_public_id") || null, purchased_on: form.get("purchased_on"),
                reference: form.get("reference") || null,
                lines: [{
                  item_public_id: form.get("item_public_id"), quantity: Number(form.get("quantity")),
                  unit_cost_minor: Number(form.get("purchase_unit_cost_minor")),
                }],
              });
            }}>
              <label>{t("Supplier (optional)")}<select name="supplier_public_id"><option value="">{t("Not specified")}</option>{suppliers.filter((supplier) => supplier.status === "active").map((supplier) => <option key={supplier.public_id} value={supplier.public_id}>{supplier.name}</option>)}</select></label>
              <label>{t("Item")}<select name="item_public_id" required><option value="">{t("Select item")}</option>{items.filter((item) => item.status === "active").map((item) => <option key={item.public_id} value={item.public_id}>{item.name} · {item.sku ?? item.category.name}</option>)}</select></label>
              <label>{t("Quantity")}<input name="quantity" type="number" min="1" required /></label>
              <label>{t("Unit cost (minor units)")}<input name="purchase_unit_cost_minor" type="number" min="0" required /></label>
              <label>{t("Purchase date")}<input name="purchased_on" type="date" defaultValue={new Date().toISOString().slice(0, 10)} required /></label>
              <label>{t("Reference")}<input name="reference" maxLength={120} /></label>
              <button disabled={busy || items.length === 0} type="submit">{t("Record purchase")}</button>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Issue stock")}</h2>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submit(event, "inventory/issue", t("Stock issue recorded."), {
                item_public_id: form.get("item_public_id"), quantity_delta: Number(form.get("quantity")),
                reason: form.get("reason"),
              });
            }}>
              <label>{t("Item")}<select name="item_public_id" required><option value="">{t("Select item")}</option>{items.filter((item) => item.status === "active").map((item) => <option key={item.public_id} value={item.public_id}>{item.name} · {formatNumber(item.quantity_on_hand)} {t("in stock")}</option>)}</select></label>
              <label>{t("Quantity")}<input name="quantity" type="number" min="1" required /></label>
              <label>{t("Reason")}<input name="reason" required maxLength={500} /></label>
              <button disabled={busy || items.length === 0} type="submit">{t("Issue stock")}</button>
            </form>
          </section>
          <section className="student-card">
            <h2>{t("Adjust stock")}</h2>
            <p>{t("Use a positive quantity to add counted stock or a negative quantity to remove it.")}</p>
            <form className="form-grid" onSubmit={(event) => {
              const form = new FormData(event.currentTarget);
              void submit(event, "inventory/adjustments", t("Stock adjustment recorded."), {
                item_public_id: form.get("item_public_id"), quantity_delta: Number(form.get("quantity_delta")),
                reason: form.get("reason"),
              });
            }}>
              <label>{t("Item")}<select name="item_public_id" required><option value="">{t("Select item")}</option>{items.filter((item) => item.status === "active").map((item) => <option key={item.public_id} value={item.public_id}>{item.name} · {formatNumber(item.quantity_on_hand)} {t("in stock")}</option>)}</select></label>
              <label>{t("Quantity adjustment (+/-)")}<input name="quantity_delta" type="number" step="1" required /></label>
              <label>{t("Reason")}<input name="reason" required maxLength={500} /></label>
              <button disabled={busy || items.length === 0} type="submit">{t("Save adjustment")}</button>
            </form>
          </section>
        </div>
      )}

      {canRead && (
        <>
          <section className="student-card">
            <h2>{t("Inventory items")}</h2>
            {items.length === 0 ? <p>{t("No inventory items have been added.")}</p> : <div className="table-scroll"><table>
              <thead><tr><th>{t("Item")}</th><th>{t("Category")}</th><th>{t("Type")}</th><th>{t("Stock")}</th><th>{t("Reorder level")}</th><th>{t("Unit cost (minor units)")}</th><th>{t("Preferred supplier")}</th></tr></thead>
              <tbody>{items.map((item) => <tr key={item.public_id}>
                <td>{item.name}{item.sku ? ` · ${item.sku}` : ""}</td><td>{item.category.name}</td><td>{t(item.item_type === "stationery" ? "Stationery" : item.item_type === "asset" ? "Asset" : item.item_type === "furniture" ? "Furniture" : "Other")}</td>
                <td>{formatNumber(item.quantity_on_hand)} {item.unit}{item.quantity_on_hand <= item.reorder_level && <strong> · {t("Low stock")}</strong>}</td>
                <td>{formatNumber(item.reorder_level)}</td><td>{formatNumber(item.unit_cost_minor)}</td><td>{item.preferred_supplier?.name ?? "—"}</td>
              </tr>)}</tbody>
            </table></div>}
          </section>
          <section className="student-card">
            <h2>{t("Suppliers")}</h2>
            {suppliers.length === 0 ? <p>{t("No suppliers have been registered.")}</p> : <div className="table-scroll"><table>
              <thead><tr><th>{t("Supplier name")}</th><th>{t("Contact name")}</th><th>{t("Email address")}</th><th>{t("Phone")}</th><th>{t("Status")}</th></tr></thead>
              <tbody>{suppliers.map((supplier) => <tr key={supplier.public_id}><td>{supplier.name}</td><td>{supplier.contact_name ?? "—"}</td><td>{supplier.email ?? "—"}</td><td>{supplier.phone ?? "—"}</td><td>{t(supplier.status === "active" ? "Active" : "Inactive")}</td></tr>)}</tbody>
            </table></div>}
          </section>
          <section className="student-card">
            <h2>{t("Purchases")}</h2>
            {purchases.length === 0 ? <p>{t("No purchases have been recorded.")}</p> : <div className="table-scroll"><table>
              <thead><tr><th>{t("Date")}</th><th>{t("Reference")}</th><th>{t("Supplier")}</th><th>{t("Items")}</th><th>{t("Status")}</th></tr></thead>
              <tbody>{purchases.map((purchase) => <tr key={purchase.public_id}><td>{formatDate(purchase.purchased_on)}</td><td>{purchase.reference ?? "—"}</td><td>{purchase.supplier?.name ?? "—"}</td><td>{purchase.lines.map((line) => `${line.item_name} × ${line.quantity}`).join(", ")}</td><td>{purchase.reversed ? t("Reversed") : t("Received")}</td></tr>)}</tbody>
            </table></div>}
          </section>
          <section className="student-card">
            <h2>{t("Stock movement history")}</h2>
            <p>{t("Movements are append-only; corrections create linked reversals.")}</p>
            {movements.length === 0 ? <p>{t("No stock movements have been recorded.")}</p> : <div className="table-scroll"><table>
              <thead><tr><th>{t("Date")}</th><th>{t("Item")}</th><th>{t("Movement")}</th><th>{t("Quantity change")}</th><th>{t("Reason")}</th>{canManage && <th>{t("Actions")}</th>}</tr></thead>
              <tbody>{movements.map((movement) => <tr key={movement.public_id}>
                <td>{formatDate(movement.occurred_at)}</td><td>{movement.item_name}</td>
                <td>{t(movement.movement_type === "purchase" ? "Purchase" : movement.movement_type === "issue" ? "Issue" : movement.movement_type === "adjustment" ? "Adjustment" : "Reversal")}</td>
                <td>{movement.quantity_delta > 0 ? "+" : ""}{formatNumber(movement.quantity_delta)}</td><td>{movement.reason ?? "—"}</td>
                {canManage && <td>{movement.movement_type !== "reversal" && <button className="button-secondary" disabled={busy} onClick={() => void reverseMovement(movement)} type="button">{t("Reverse")}</button>}</td>}
              </tr>)}</tbody>
            </table></div>}
          </section>
        </>
      )}
    </main>
  );
}
