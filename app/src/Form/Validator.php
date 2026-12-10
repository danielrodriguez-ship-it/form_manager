<?php
declare(strict_types=1);
namespace M17\Form;

/** Compatibility facade; published rules live in the version-specific adapter. */
final class Validator
{
    public readonly array $schema;
    private Versions\M17V1 $rules;
    public function __construct(?Contract $contract = null)
    {
        $this->rules = new Versions\M17V1($contract ?? new Contract());
        $this->schema = $this->rules->schema;
    }
    public function validate(\stdClass $data): void { $this->rules->validate($data); }
    public function normalize(\stdClass $data): \stdClass { return $this->rules->normalize($data); }
    public function completion(\stdClass $data): array { return $this->rules->completion($data); }
}
