<?php

namespace App\Http\Requests;

use App\Models\Institution;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

abstract class TenantFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function institution(): Institution
    {
        $institution = $this->attributes->get('currentInstitution');
        if (! $institution instanceof Institution) {
            throw new LogicException('Tenant context middleware must run before tenant form requests.');
        }

        return $institution;
    }
}
