<?php

function alert($type, $message)
{
    $styles = [
        'success' => 'bg-green-100 border-green-500 text-green-700',
        'danger'  => 'bg-red-100 border-red-500 text-red-700',
        'warning' => 'bg-yellow-100 border-yellow-500 text-yellow-700',
        'info'    => 'bg-blue-100 border-blue-500 text-blue-700',
    ];

    $style = $styles[$type] ?? $styles['info'];

    return '
        <div class="' . $style . ' border-l-4 p-4 rounded mb-4">
            ' . $message . '
        </div>
    ';
}
