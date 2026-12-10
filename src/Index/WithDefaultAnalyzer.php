<?php

namespace Rapidez\Core\Index;

class WithDefaultAnalyzer
{
    public function getSettings(): array
    {
        return [
            'index' => [
                'analysis' => [
                    'analyzer' => [
                        'default' => [
                            'char_filter' => ['html_strip'],
                            'tokenizer'   => 'standard',
                            'filter'      => ['lowercase', 'asciifolding'],
                        ],
                    ],
                ],
            ],
        ];
    }
}
