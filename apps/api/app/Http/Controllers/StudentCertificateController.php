<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Services\StudentCertificateService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class StudentCertificateController
{
    public function students(Request $request, StudentCertificateService $certificates)
    {
        return response()->json(['data' => $certificates->students($this->institution($request))]);
    }

    public function templates(Request $request, StudentCertificateService $certificates)
    {
        return response()->json(['data' => $certificates->templates($this->institution($request))]);
    }

    public function storeTemplate(Request $request, StudentCertificateService $certificates)
    {
        $data = $request->validate([
            'certificate_type' => ['required', Rule::in(['transfer', 'character', 'testimonial', 'custom'])],
            'name' => ['required', 'string', 'max:120'],
            'content' => ['required', 'string', 'max:12000'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ]);

        return response()->json([
            'data' => $certificates->createTemplate(
                $this->institution($request),
                $request->user(),
                $data,
                $request,
            ),
        ], 201);
    }

    public function updateTemplate(string $template, Request $request, StudentCertificateService $certificates)
    {
        $data = $request->validate([
            'certificate_type' => ['sometimes', Rule::in(['transfer', 'character', 'testimonial', 'custom'])],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'content' => ['sometimes', 'required', 'string', 'max:12000'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ]);

        return response()->json([
            'data' => $certificates->updateTemplate(
                $this->institution($request),
                $request->user(),
                $template,
                $data,
                $request,
            ),
        ]);
    }

    public function index(Request $request, StudentCertificateService $certificates)
    {
        return response()->json(['data' => $certificates->certificates($this->institution($request))]);
    }

    public function issue(Request $request, StudentCertificateService $certificates)
    {
        $data = $request->validate([
            'student_public_id' => ['required', 'string', 'size:26'],
            'template_public_id' => ['required', 'string', 'size:26'],
            'certificate_number' => ['required', 'string', 'max:80'],
            'issued_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'custom_text' => ['nullable', 'string', 'max:2000'],
        ]);

        return response()->json([
            'data' => $certificates->issue(
                $this->institution($request),
                $request->user(),
                $data,
                $request,
            ),
        ], 201);
    }

    public function revoke(string $certificate, Request $request, StudentCertificateService $certificates)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        return response()->json([
            'data' => $certificates->revoke(
                $this->institution($request),
                $request->user(),
                $certificate,
                $data['reason'],
                $request,
            ),
        ]);
    }

    public function pdf(string $certificate, Request $request, StudentCertificateService $certificates): Response
    {
        $details = $certificates->certificateForPrint(
            $this->institution($request),
            $certificate,
            $request->user(),
            $request,
        );

        return Pdf::loadView('certificates.print', ['certificate' => $details])
            ->setPaper('a4', 'landscape')
            ->setOptions(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false])
            ->download('certificate-'.preg_replace('/[^A-Za-z0-9._-]/', '_', $details['snapshot']['certificate_number']).'.pdf');
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('currentInstitution');
    }
}
