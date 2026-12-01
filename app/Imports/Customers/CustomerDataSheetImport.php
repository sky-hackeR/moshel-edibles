<?php

namespace App\Imports\Customers;

use App\Models\Customer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;

class CustomerDataSheetImport implements ToCollection, WithHeadingRow, WithValidation
{
    public int $createdCount = 0;
    public int $updatedCount = 0;
    public int $skippedCount = 0;
    public array $errorsList = [];

    public function rules(): array
    {
        return [
            '*.name'    => 'required|string|max:190',
            '*.email'   => 'required|email|max:190',
            '*.phone'   => 'nullable|string|max:50',
            '*.address' => 'nullable|string|max:500',
            '*.status'  => 'nullable|string|max:50',
        ];
    }

    public function collection(Collection $rows)
    {
        DB::transaction(function () use ($rows) {
            foreach ($rows as $index => $row) {
                $name = trim($row['name'] ?? '');
                $email = strtolower(trim($row['email'] ?? ''));

                if (empty($name) || empty($email)) {
                    $this->skippedCount++;
                    continue;
                }

                $id = !empty($row['id']) ? (int) $row['id'] : null;
                $phone = !empty($row['phone']) ? trim($row['phone']) : null;
                $address = !empty($row['address']) ? trim($row['address']) : null;
                $status = !empty($row['status']) ? strtolower(trim($row['status'])) : 'active';

                $customer = null;
                if ($id) {
                    $customer = Customer::find($id);
                }
                if (!$customer) {
                    $customer = Customer::where('email', $email)->first();
                }

                if ($customer) {
                    $customer->update([
                        'name'    => $name,
                        'email'   => $email,
                        'phone'   => $phone ?? $customer->phone,
                        'address' => $address ?? $customer->address,
                        'status'  => $status,
                    ]);
                    $this->updatedCount++;
                } else {
                    Customer::create([
                        'name'     => $name,
                        'email'    => $email,
                        'password' => Hash::make(Str::random(12)),
                        'phone'    => $phone,
                        'address'  => $address,
                        'status'   => $status,
                    ]);
                    $this->createdCount++;
                }
            }
        });
    }
}
