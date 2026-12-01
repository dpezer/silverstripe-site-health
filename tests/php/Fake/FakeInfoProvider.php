<?php

namespace Dpws\SiteHealth\Tests\Fake;

use Dpws\SiteHealth\Info\InfoField;
use Dpws\SiteHealth\Info\InfoProvider;
use Dpws\SiteHealth\Info\InfoSection;
use SilverStripe\Dev\TestOnly;

class FakeInfoProvider implements InfoProvider, TestOnly
{
    public function getSections(): array
    {
        return [
            new InfoSection(
                key: 'fake',
                label: 'Fake section',
                fields: [
                    'visible' => new InfoField('Visible field', 'shown and exported'),
                    'hidden' => new InfoField('Hidden field', 'secret.example.com', true),
                    'flag' => new InfoField('A flag', true),
                    'list' => new InfoField('A list', ['alpha' => '1', 'beta' => false]),
                    'markup' => new InfoField('<b>Label</b>', '<script>alert(1)</script>'),
                ],
                description: 'About the fake section',
                showCount: true,
            ),
        ];
    }
}
