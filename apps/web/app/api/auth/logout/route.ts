import { NextRequest, NextResponse } from "next/server";

const accessCookie = "ems_access_token";

function apiBaseUrl(): string {
  const configured =
    process.env.EMS_API_INTERNAL_URL ?? "http://127.0.0.1:8000/api/v1";
  return configured.replace(/\/$/, "");
}

function clearCookie(response: NextResponse): void {
  response.cookies.set(accessCookie, "", {
    httpOnly: true,
    secure: process.env.NODE_ENV === "production",
    sameSite: "lax",
    path: "/",
    maxAge: 0,
  });
}

export async function POST(request: NextRequest) {
  const token = request.cookies.get(accessCookie)?.value;
  if (!token) {
    const response = new NextResponse(null, { status: 204 });
    clearCookie(response);
    return response;
  }

  let upstream: Response;
  try {
    upstream = await fetch(`${apiBaseUrl()}/auth/logout`, {
      method: "POST",
      headers: {
        Accept: "application/json",
        Authorization: `Bearer ${token}`,
      },
      cache: "no-store",
    });
  } catch (error) {
    console.error("EMS logout API request failed.", error);
    return NextResponse.json(
      { message: "Could not revoke the current session. Please retry." },
      { status: 502 },
    );
  }

  if (!upstream.ok) {
    const body = await upstream.json().catch(() => ({
      message: "The EMS authentication service rejected the logout request.",
    }));
    return NextResponse.json(body, { status: upstream.status });
  }

  const response = new NextResponse(null, { status: 204 });
  clearCookie(response);

  return response;
}
