<?php
declare(strict_types=1);
namespace M17\Pdf;

use M17\Config;
use M17\Form\Contract;

final class M17Pdf
{
    public function __construct(private Config $config) {}
    public function generate(array $application, array $signature, string $destination): void
    {
        $contract = new Contract($application['form_version_id'], $application['contract_sha256']);
        (new Versions\M17V1($this->config, $contract))->generate($application, $signature, $destination);
    }
}
