<?php

namespace App\Services;

use App\Models\Hostel;
use App\Models\HostelAllocation;
use App\Models\HostelFeeAssignment;
use App\Models\HostelFeeConfiguration;
use App\Models\HostelRoom;
use App\Models\Institution;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class HostelService
{
    public function __construct(private readonly AuditLogger $auditLogger)
    {
    }

    public function hostels(Institution $institution): array
    {
        return Hostel::query()->withCount(['rooms'])
            ->where('institution_id', $institution->id)->orderBy('name')->get()
            ->map(fn (Hostel $hostel): array => [
                'public_id' => $hostel->public_id,
                'name' => $hostel->name,
                'address' => $hostel->address,
                'gender' => $hostel->gender,
                'status' => $hostel->status,
                'room_count' => $hostel->rooms_count,
            ])->all();
    }

    public function createHostel(Institution $institution, User $actor, array $data, Request $request): array
    {
        $hostel = DB::transaction(function () use ($institution, $actor, $data, $request): Hostel {
            if (Hostel::query()->where('institution_id', $institution->id)
                ->whereRaw('lower(name) = ?', [mb_strtolower(trim($data['name']))])->exists()) {
                throw new ConflictHttpException('A hostel with this name already exists.');
            }
            $hostel = Hostel::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'name' => trim($data['name']),
                'address' => isset($data['address']) ? trim($data['address']) : null,
                'gender' => $data['gender'],
                'status' => 'active',
            ]);
            $this->auditLogger->record('hostel.created', $actor, $institution, $hostel, [
                'name' => $hostel->name,
                'gender' => $hostel->gender,
            ], $request);
            return $hostel;
        });
        return ['public_id' => $hostel->public_id, 'name' => $hostel->name, 'address' => $hostel->address, 'gender' => $hostel->gender, 'status' => $hostel->status, 'room_count' => 0];
    }

    public function rooms(Institution $institution): array
    {
        return HostelRoom::query()->with('hostel')
            ->where('institution_id', $institution->id)->orderBy('room_number')->get()
            ->map(fn (HostelRoom $room): array => [
                'public_id' => $room->public_id,
                'hostel_public_id' => $room->hostel->public_id,
                'hostel_name' => $room->hostel->name,
                'room_number' => $room->room_number,
                'bed_capacity' => $room->bed_capacity,
                'occupied_beds' => $room->occupied_beds,
                'available_beds' => $room->bed_capacity - $room->occupied_beds,
                'status' => $room->status,
            ])->all();
    }

    public function createRoom(Institution $institution, User $actor, array $data, Request $request): array
    {
        $room = DB::transaction(function () use ($institution, $actor, $data, $request): HostelRoom {
            $hostel = Hostel::query()->where('institution_id', $institution->id)
                ->where('public_id', $data['hostel_public_id'])->lockForUpdate()->first();
            if ($hostel === null) throw new NotFoundHttpException('Hostel not found.');
            if ($hostel->status !== 'active') throw ValidationException::withMessages(['hostel_public_id' => 'An active hostel is required.']);
            if (HostelRoom::query()->where('institution_id', $institution->id)->where('hostel_id', $hostel->id)
                ->whereRaw('lower(room_number) = ?', [mb_strtolower(trim($data['room_number']))])->exists()) {
                throw new ConflictHttpException('A room with this number already exists in the hostel.');
            }
            $room = HostelRoom::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'hostel_id' => $hostel->id,
                'room_number' => trim($data['room_number']),
                'bed_capacity' => $data['bed_capacity'],
                'occupied_beds' => 0,
                'status' => 'active',
            ]);
            $this->auditLogger->record('hostel.room.created', $actor, $institution, $room, [
                'hostel_public_id' => $hostel->public_id,
                'room_number' => $room->room_number,
                'bed_capacity' => $room->bed_capacity,
            ], $request);
            return $room;
        });
        return ['public_id' => $room->public_id, 'room_number' => $room->room_number, 'bed_capacity' => $room->bed_capacity, 'occupied_beds' => 0, 'available_beds' => $room->bed_capacity, 'status' => $room->status];
    }

    public function students(Institution $institution): array
    {
        return Student::query()->where('institution_id', $institution->id)->where('status', 'admitted')
            ->orderBy('full_name')->get(['public_id', 'student_number', 'full_name'])
            ->map(fn (Student $student): array => ['public_id' => $student->public_id, 'student_number' => $student->student_number, 'full_name' => $student->full_name])->all();
    }

    public function allocations(Institution $institution): array
    {
        return HostelAllocation::query()->with(['student', 'hostel', 'room'])
            ->where('institution_id', $institution->id)->orderByDesc('created_at')->get()
            ->map(fn (HostelAllocation $allocation): array => [
                'public_id' => $allocation->public_id,
                'student_number' => $allocation->student->student_number,
                'student_name' => $allocation->student->full_name,
                'hostel_name' => $allocation->hostel->name,
                'room_number' => $allocation->room->room_number,
                'starts_on' => $allocation->starts_on->toDateString(),
                'ends_on' => $allocation->ends_on?->toDateString(),
                'status' => $allocation->status,
            ])->all();
    }

    public function allocate(Institution $institution, User $actor, array $data, Request $request): array
    {
        $allocation = DB::transaction(function () use ($institution, $actor, $data, $request): HostelAllocation {
            $student = Student::query()->where('institution_id', $institution->id)
                ->where('public_id', $data['student_public_id'])->first();
            if ($student === null) throw new NotFoundHttpException('Student not found.');
            if ($student->status !== 'admitted') throw ValidationException::withMessages(['student_public_id' => 'An admitted student is required.']);
            if (HostelAllocation::query()->where('institution_id', $institution->id)
                ->where('student_id', $student->id)->where('status', 'active')->exists()) {
                throw new ConflictHttpException('This student already has an active hostel allocation.');
            }
            $hostel = Hostel::query()->where('institution_id', $institution->id)
                ->where('public_id', $data['hostel_public_id'])->first();
            if ($hostel === null) throw new NotFoundHttpException('Hostel not found.');
            if ($hostel->status !== 'active') throw ValidationException::withMessages(['hostel_public_id' => 'An active hostel is required.']);
            $room = HostelRoom::query()->where('institution_id', $institution->id)
                ->where('hostel_id', $hostel->id)->where('public_id', $data['room_public_id'])->lockForUpdate()->first();
            if ($room === null) throw new NotFoundHttpException('Room not found in this hostel.');
            if ($room->status !== 'active') throw ValidationException::withMessages(['room_public_id' => 'An active room is required.']);
            if ($room->occupied_beds >= $room->bed_capacity) throw new ConflictHttpException('The room has no available beds.');

            $allocation = HostelAllocation::query()->create([
                'public_id' => (string) Str::ulid(),
                'institution_id' => $institution->id,
                'hostel_id' => $hostel->id,
                'room_id' => $room->id,
                'student_id' => $student->id,
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'] ?? null,
                'status' => 'active',
            ]);
            $room->increment('occupied_beds');
            $this->auditLogger->record('hostel.student.allocated', $actor, $institution, $allocation, [
                'student_public_id' => $student->public_id,
                'hostel_public_id' => $hostel->public_id,
                'room_public_id' => $room->public_id,
            ], $request);
            return $allocation;
        });
        return ['public_id' => $allocation->public_id, 'starts_on' => $allocation->starts_on->toDateString(), 'status' => $allocation->status];
    }

    public function release(Institution $institution, User $actor, string $allocationPublicId, Request $request): array
    {
        $allocation = DB::transaction(function () use ($institution, $actor, $allocationPublicId, $request): HostelAllocation {
            $allocation = HostelAllocation::query()->where('institution_id', $institution->id)
                ->where('public_id', $allocationPublicId)->lockForUpdate()->first();
            if ($allocation === null) throw new NotFoundHttpException('Allocation not found.');
            if ($allocation->status !== 'active') throw new ConflictHttpException('The allocation is not active.');
            $allocation->forceFill(['status' => 'released', 'ends_on' => today()])->save();
            $room = HostelRoom::query()->where('institution_id', $institution->id)
                ->whereKey($allocation->room_id)->lockForUpdate()->firstOrFail();
            if ($room->occupied_beds > 0) $room->decrement('occupied_beds');
            $this->auditLogger->record('hostel.student.released', $actor, $institution, $allocation, [], $request);
            return $allocation;
        });
        return ['public_id' => $allocation->public_id, 'status' => $allocation->status, 'ends_on' => $allocation->ends_on?->toDateString()];
    }

    public function fees(Institution $institution): array
    {
        return HostelFeeConfiguration::query()->where('institution_id', $institution->id)->orderBy('name')->get()
            ->map(fn (HostelFeeConfiguration $fee): array => [
                'public_id' => $fee->public_id, 'name' => $fee->name, 'amount_minor' => $fee->amount_minor,
                'billing_period' => $fee->billing_period, 'currency' => $fee->currency, 'status' => $fee->status,
            ])->all();
    }

    public function createFee(Institution $institution, User $actor, array $data, Request $request): array
    {
        $fee = DB::transaction(function () use ($institution, $actor, $data, $request): HostelFeeConfiguration {
            $fee = HostelFeeConfiguration::query()->create([
                'public_id' => (string) Str::ulid(), 'institution_id' => $institution->id,
                'name' => trim($data['name']), 'amount_minor' => $data['amount_minor'],
                'billing_period' => $data['billing_period'], 'currency' => 'BDT', 'status' => 'active',
            ]);
            $this->auditLogger->record('hostel.fee.created', $actor, $institution, $fee, ['name' => $fee->name, 'amount_minor' => $fee->amount_minor], $request);
            return $fee;
        });
        return ['public_id' => $fee->public_id, 'name' => $fee->name, 'amount_minor' => $fee->amount_minor, 'billing_period' => $fee->billing_period, 'currency' => $fee->currency, 'status' => $fee->status];
    }

    public function feeAssignments(Institution $institution): array
    {
        return HostelFeeAssignment::query()->with(['student', 'fee'])
            ->where('institution_id', $institution->id)->orderByDesc('assigned_at')->get()
            ->map(fn (HostelFeeAssignment $assignment): array => [
                'public_id' => $assignment->public_id,
                'student_number' => $assignment->student->student_number,
                'student_name' => $assignment->student->full_name,
                'fee_name' => $assignment->fee->name,
                'amount_minor' => $assignment->fee->amount_minor,
                'invoice_linked' => false,
            ])->all();
    }

    public function assignFee(Institution $institution, User $actor, array $data, Request $request): array
    {
        $assignment = DB::transaction(function () use ($institution, $actor, $data, $request): HostelFeeAssignment {
            $student = Student::query()->where('institution_id', $institution->id)->where('public_id', $data['student_public_id'])->first();
            if ($student === null) throw new NotFoundHttpException('Student not found.');
            $fee = HostelFeeConfiguration::query()->where('institution_id', $institution->id)->where('public_id', $data['fee_public_id'])->first();
            if ($fee === null) throw new NotFoundHttpException('Hostel fee not found.');
            if ($fee->status !== 'active') throw ValidationException::withMessages(['fee_public_id' => 'An active hostel fee is required.']);
            if (HostelFeeAssignment::query()->where('institution_id', $institution->id)->where('student_id', $student->id)->where('fee_configuration_id', $fee->id)->exists()) {
                throw new ConflictHttpException('This hostel fee is already assigned to the student.');
            }
            $assignment = HostelFeeAssignment::query()->create([
                'public_id' => (string) Str::ulid(), 'institution_id' => $institution->id,
                'fee_configuration_id' => $fee->id, 'student_id' => $student->id, 'assigned_at' => now(),
            ]);
            $this->auditLogger->record('hostel.fee.assigned', $actor, $institution, $assignment, ['student_public_id' => $student->public_id, 'fee_public_id' => $fee->public_id], $request);
            return $assignment;
        });
        return ['public_id' => $assignment->public_id, 'invoice_linked' => false];
    }
}
