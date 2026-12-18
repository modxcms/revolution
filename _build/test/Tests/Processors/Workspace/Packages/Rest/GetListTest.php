<?php

/*
 * This file is part of the MODX Revolution package.
 *
 * Copyright (c) MODX, LLC
 *
 * For complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 *
 * @package modx-test
 */
namespace MODX\Revolution\Tests\Processors\Workspace\Packages\Rest;

use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Processors\Workspace\Packages\Rest\GetList;

/**
 * Tests for the Workspace/Packages/Rest/GetList processor.
 *
 * @package modx-test
 * @subpackage modx
 * @group Processors
 * @group WorkspaceProcessors
 * @group PackagesProcessors
 */
class GetListTest extends MODxTestCase
{
    /**
     * Run the processor against a stubbed provider.
     *
     * @param array $packages The package rows the provider returns
     * @return array Decoded processor output
     */
    protected function runProcessor(array $packages): array
    {
        $processor = new GetList($this->modx, []);
        $processor->provider = new class ($packages) {
            /** @var array */
            private $packages;

            public function __construct(array $packages)
            {
                $this->packages = $packages;
            }

            public function find($properties)
            {
                return [count($this->packages), $this->packages];
            }
        };

        return json_decode($processor->process(), true);
    }

    public function testRendersMarkdownInProviderFields()
    {
        $result = $this->runProcessor([[
            'name' => 'Omise',
            'description' => 'See [Omise](https://www.omise.co).',
            'instructions' => "## Setup\n\nEnable the module.",
            'changelog' => '- Added 3D Secure',
        ]]);

        $package = $result['results'][0];
        $this->assertStringContainsString('<a href="https://www.omise.co">Omise</a>', $package['description']);
        $this->assertStringContainsString('<h2>Setup</h2>', $package['instructions']);
        $this->assertStringContainsString('<li>Added 3D Secure</li>', $package['changelog']);
    }

    public function testPassesProviderHtmlThrough()
    {
        $html = '<p>License status: <strong>active</strong></p>';
        $result = $this->runProcessor([[
            'name' => 'Modmore Extra',
            'description' => $html,
        ]]);

        $this->assertStringContainsString('<strong>active</strong>', $result['results'][0]['description']);
    }

    public function testLeavesLicenseAndNonStringFieldsUntouched()
    {
        $result = $this->runProcessor([[
            'name' => 'Omise',
            'license' => 'GPLv2',
            'downloads' => 412,
            'changelog' => null,
        ]]);

        $package = $result['results'][0];
        $this->assertSame('GPLv2', $package['license']);
        $this->assertSame(412, $package['downloads']);
        $this->assertNull($package['changelog']);
    }

    public function testSkipsPackagesWithoutNameAndKeepsTotal()
    {
        $result = $this->runProcessor([
            ['name' => ''],
            ['name' => 'Omise', 'description' => 'Gateway'],
        ]);

        $this->assertCount(1, $result['results']);
        $this->assertSame(2, $result['total']);
        $this->assertSame('Omise', $result['results'][0]['name']);
    }
}
