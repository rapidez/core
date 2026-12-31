<?php

namespace Rapidez\Core\Index;

class WithEncrypted
{
    public function getMapping(): array
    {
        return [
            'properties' => [
                'encrypted' => [
                    'type'    => 'object',
                    'enabled' => false,
                ],
            ],
        ];
    }
}
