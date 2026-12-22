<?php

namespace App\Http\Requests\Admin;

use App\Enums\CustomerStatus;
use App\Models\Package;
use App\Models\Pop;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use SplFileObject;

/**
 * A customer spreadsheet saved as CSV, with the POP, package and status for rows
 * that do not say. Columns are matched by their heading; unknown ones are ignored.
 */
class ImportCsvRequest extends FormRequest
{
    // shortcut: rows are saved in the request, so a file is capped; queue the import if ISPs need bigger files.
    public const MAX_ROWS = 2000;

    /** Heading => customer field. */
    private const COLUMNS = [
        'name' => 'name', 'phone' => 'phone', 'mobile' => 'phone', 'email' => 'email', 'address' => 'address',
        'username' => 'pppoe_username', 'pppoe_username' => 'pppoe_username',
        'password' => 'pppoe_password', 'pppoe_password' => 'pppoe_password',
        'mac' => 'mac_address', 'mac_address' => 'mac_address', 'nid' => 'nid',
        'package' => 'package', 'connection_type' => 'connection_type', 'status' => 'status', 'paid_until' => 'paid_until',
    ];

    /** @var array<int, array<string, string>>|null line number => row */
    private ?array $parsed = null;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // shortcut: CSV only; .xlsx needs a spreadsheet library, so staff use "Save as CSV UTF-8".
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:4096'],
            'pop_id' => ['required', 'integer', Rule::in(Pop::visibleTo($this->user('web'))->pluck('id'))],
            'package_id' => ['required', 'integer', 'exists:packages,id'],
            'status' => ['required', Rule::enum(CustomerStatus::class)->only([CustomerStatus::Pending, CustomerStatus::Active])],
            'check_only' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['file.mimes' => __('Save the spreadsheet as CSV (UTF-8) and choose that file.')];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $rows = $this->parsed();

            if ($rows === []) {
                $validator->errors()->add('file', __('The file has no customers. The first row must be the headings, with at least a "name" column.'));
            } elseif (count($rows) > self::MAX_ROWS) {
                $validator->errors()->add('file', __('Import at most :max customers at a time; split the file.', ['max' => number_format(self::MAX_ROWS)]));
            }
        }];
    }

    /**
     * Customer form fields per spreadsheet line, blanks filled from the form.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rows(): array
    {
        $packages = Package::query()->pluck('id', 'name')->mapWithKeys(fn (int $id, string $name) => [mb_strtolower($name) => $id]);
        $rows = [];

        foreach ($this->parsed() as $line => $row) {
            $package = mb_strtolower(trim($row['package'] ?? ''));
            $type = strtolower(trim($row['connection_type'] ?? ''));
            $type = $type !== '' ? $type : (trim($row['mac_address'] ?? '') !== '' && trim($row['pppoe_username'] ?? '') === '' ? 'dhcp' : 'pppoe');
            $status = strtolower(trim($row['status'] ?? ''));

            $rows[$line] = [
                ...array_intersect_key($row, array_flip(['name', 'phone', 'email', 'address', 'pppoe_username', 'pppoe_password', 'mac_address', 'nid', 'paid_until'])),
                'pop_id' => $this->integer('pop_id'),
                // An unknown package name fails the package check with that row's line.
                'package_id' => $package === '' ? $this->integer('package_id') : ($packages[$package] ?? 0),
                'status' => $status !== '' ? $status : $this->string('status')->toString(),
                'connection_type' => $type,
            ];
        }

        return $rows;
    }

    /**
     * Data lines by line number (headings are line 1), blank lines left out.
     *
     * @return array<int, array<string, string>>
     */
    private function parsed(): array
    {
        if ($this->parsed !== null) {
            return $this->parsed;
        }

        $file = new SplFileObject((string) $this->file('file')?->getRealPath());
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);
        $headings = null;
        $rows = [];

        foreach ($file as $index => $cells) {
            if (! is_array($cells) || $cells === [null]) {
                continue;
            }

            $cells = array_map(fn ($cell) => trim((string) $cell), $cells);

            if ($headings === null) {
                // Excel's "CSV UTF-8" starts with a byte order mark.
                $cells[0] = (string) preg_replace('/^\x{FEFF}/u', '', $cells[0]);
                $headings = array_map(fn (string $heading) => self::COLUMNS[str_replace([' ', '-'], '_', strtolower($heading))] ?? null, $cells);

                if (! in_array('name', $headings, true)) {
                    return $this->parsed = [];
                }

                continue;
            }

            $row = [];

            foreach ($headings as $i => $field) {
                if ($field !== null && ($cells[$i] ?? '') !== '') {
                    $row[$field] = $cells[$i];
                }
            }

            if ($row !== []) {
                $rows[(int) $index + 1] = $row;
            }

            if (count($rows) > self::MAX_ROWS) {
                break;
            }
        }

        return $this->parsed = $rows;
    }
}
