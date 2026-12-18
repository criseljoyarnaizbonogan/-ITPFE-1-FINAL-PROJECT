<?php
use App\Core\View;

if (!function_exists('e')) {
    function e(mixed $v): string { return View::e($v); }
    function url(string $p = '/'): string { return View::url($p); }
    function asset(string $p): string { return View::asset($p); }
    function icon(string $name, string $class = ''): string { return '<svg class="i ' . e($class) . '" aria-hidden="true"><use href="#i-' . e($name) . '"/></svg>'; }
    function initials(string $name): string {
        $parts = preg_split('/\s+/', trim($name));
        return strtoupper(mb_substr($parts[0] ?? '', 0, 1) . mb_substr(end($parts) ?: '', 0, 1));
    }
}
