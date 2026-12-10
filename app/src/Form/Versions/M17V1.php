<?php
declare(strict_types=1);
namespace M17\Form\Versions;

use M17\Http\HttpError;

final class M17V1
{
    public readonly array $schema;
    public function __construct(\M17\Form\Contract $contract)
    { $this->schema = $contract->schema(); }

    public function validate(\stdClass $data): void
    {
        if (property_exists($data, 'q24')) { throw new HttpError(403, 'La firma solo se acepta mediante /sign.'); }
        $this->node($data, $this->schema, 'form_data');
    }
    private function node(mixed $value, array $schema, string $path): void
    {
        $types = (array) ($schema['type'] ?? []);
        $actual = match (true) {
            $value === null => 'null', is_bool($value) => 'boolean', is_string($value) => 'string',
            is_int($value), is_float($value) => 'number', is_array($value) => 'array',
            $value instanceof \stdClass => 'object', default => 'invalid'
        };
        if (!in_array($actual, $types, true)) { throw new HttpError(422, 'Tipo de dato inválido.', ['field' => $path]); }
        if ($value === null) { return; }
        if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) { throw new HttpError(422, 'Opción inválida.', ['field' => $path]); }
        if ($actual === 'object') {
            foreach (get_object_vars($value) as $key => $child) {
                if (!isset($schema['properties'][$key])) { throw new HttpError(422, 'Campo desconocido.', ['field' => $path . '.' . $key]); }
                $this->node($child, $schema['properties'][$key], $path . '.' . $key);
            }
        } elseif ($actual === 'array') {
            if (count($value) > 200) { throw new HttpError(422, 'Máximo técnico: 200 filas por tabla.', ['field' => $path]); }
            foreach ($value as $i => $row) { $this->node($row, $schema['items'], $path . '.' . $i); }
        } elseif ($actual === 'string') {
            if (mb_strlen($value) > 50000 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/u', $value)) {
                throw new HttpError(422, 'Texto inválido o superior a 50.000 caracteres.', ['field' => $path]);
            }
            if (isset($schema['pattern']) && !preg_match('~' . $schema['pattern'] . '~uD', $value)) {
                throw new HttpError(422, 'Formato inválido.', ['field' => $path]);
            }
            if (($schema['format'] ?? '') === 'date') {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if (!$date || $date->format('Y-m-d') !== $value) { throw new HttpError(422, 'Fecha inválida.', ['field' => $path]); }
            }
        } elseif ($actual === 'number' && (!is_finite((float) $value) || (isset($schema['minimum']) && $value < $schema['minimum']))) {
            throw new HttpError(422, 'Número inválido.', ['field' => $path]);
        }
    }

    public function normalize(\stdClass $data): \stdClass
    {
        if (isset($data->q6) && ($data->q6->a ?? null) !== true) { $data->q6->b = null; }
        if (isset($data->q7)) {
            if (($data->q7->a ?? null) !== true) { $data->q7->b = null; }
            if (($data->q7->a ?? null) !== true || ($data->q7->b ?? null) !== true) { $data->q7->c = null; }
        }
        if (!$this->hasYes18($data) && property_exists($data, 'q19')) { $data->q19 = null; }
        return $data;
    }
    private function hasYes18(\stdClass $data): bool
    { return isset($data->q18) && in_array(true, get_object_vars($data->q18), true); }

    public function completion(\stdClass $data): array
    {
        $missing = [];
        $active = 0;
        $complete = 0;
        foreach ($this->schema['properties'] as $key => $schema) {
            if ($key === 'q24' || ($key === 'q19' && !$this->hasYes18($data))) { continue; }
            $active++;
            if ($this->answered($data->$key ?? null, $schema, $data, $data->$key ?? null)) { $complete++; }
            else { $missing[] = $key; }
        }
        return ['percentage' => (int) floor($complete * 100 / $active), 'missing_questions' => $missing];
    }
    private function condition(array $condition, \stdClass $root, mixed $row): bool
    {
        if (isset($condition['all'])) {
            foreach ($condition['all'] as $c) { if (!$this->condition($c, $root, $row)) { return false; } }
            return true;
        }
        if (isset($condition['any'])) {
            foreach ($condition['any'] as $c) { if ($this->condition($c, $root, $row)) { return true; } }
            return false;
        }
        $value = ($condition['scope'] ?? '') === 'row' ? $row : $root;
        foreach (explode('.', $condition['path']) as $part) { $value = $value instanceof \stdClass ? ($value->$part ?? null) : null; }
        return $value === $condition['equals'];
    }
    private function answered(mixed $value, array $schema, \stdClass $root, mixed $row): bool
    {
        if (isset($schema['x-activeWhen']) && !$this->condition($schema['x-activeWhen'], $root, $row)) { return true; }
        if (isset($schema['x-optionalWhen']) && $this->condition($schema['x-optionalWhen'], $root, $row)) { return true; }
        if ($value === null || (is_string($value) && trim($value) === '')) { return false; }
        if ($value instanceof \stdClass) {
            foreach ($schema['properties'] as $key => $child) {
                // End date is inapplicable for an ongoing job/visa, not an invented date.
                if (($key === 'ended' && isset($schema['properties']['job_title'])) || $key === 'ceased') { continue; }
                if (!$this->answered($value->$key ?? null, $child, $root, $value)) { return false; }
            }
            if (isset($schema['properties']['applicants']) && count($value->applicants ?? []) === 0) { return false; }
            return true;
        }
        if (is_array($value)) {
            foreach ($value as $item) { if (!$this->answered($item, $schema['items'], $root, $item)) { return false; } }
        }
        return true;
    }
}
