import { NextRequest, NextResponse } from "next/server";

interface LoginResponse {
  data?: {
    access_token?: string;
    expires_at?: string | null;
    user?: unknown;
  };
}

const accessCookie = "ems_access_token";

function apiBaseUrl(): string {
  const configured =
    process.env.EMS_API_INTERNAL_URL ?? "http://127.0.0.1:8000/api/v1";
  return configured.replace(/\/$/, "");
}

function cookieOptions() {
  return {
    httpOnly: true,
    secure: process.env.NODE_ENV === "production",
    sameSite: "lax" as const,
    path: "/",
    maxAge: 60 * 60,
  };
}

export async function POST(request: NextRequest) {
  let payload: unknown;
  try {
    payload = await request.json();
  } catch {
    return NextResponse.json({ message: "Invalid JSON request." }, { status: 400 });
  }

  let upstream: Response;
  try {
    const locale = request.cookies.get("ems_locale")?.value;
    upstream = await fetch(`${apiBaseUrl()}/auth/login`, {
      method: "POST",
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
        ...(locale === "en" || locale === "bn" ? { "Accept-Language": locale } : {}),
      },
      body: JSON.stringify(payload),
      cache: "no-store",
    });
  } catch (error) {
    console.error("EMS login API request failed.", error);
    return NextResponse.json(
      { message: "The EMS authentication service is unavailable." },
      { status: 502 },
    );
  }

  const body = (await upstream.json()) as LoginResponse;
  if (!upstream.ok) {
    return NextResponse.json(body, { status: upstream.status });
  }

  const token = body.data?.access_token;
  if (typeof token !== "string" || token.length === 0 || body.data?.user === undefined) {
    console.error("EMS login response did not contain the expected token and user.");
    return NextResponse.json(
      { message: "The EMS authentication service returned an invalid response." },
      { status: 502 },
    );
  }

  const response = NextResponse.json({
    data: {
      expires_at: body.data.expires_at ?? null,
      user: body.data.user,
    },
  });
  response.cookies.set(accessCookie, token, cookieOptions());

  return response;
}
