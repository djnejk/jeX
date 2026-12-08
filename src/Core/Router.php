<?php
declare(strict_types=1);
namespace App\Core;

final class Router
{
    private array $routes = [];
    public function add(string $method, string $path, callable $handler): void
    {
        $pattern='';
        foreach(preg_split('/(\{[a-z_]+\})/',$path,-1,PREG_SPLIT_DELIM_CAPTURE)as$part){
            if(preg_match('/^\{([a-z_]+)\}$/D',$part,$m))$pattern.='(?P<'.$m[1].'>'.($m[1]==='token'?'[a-f0-9]{64}':'[1-9][0-9]*').')';
            else $pattern.=preg_quote($part,'~');
        }
        $this->routes[] = [$method, '~^' . $pattern . '$~D', $handler];
    }
    public function dispatch(string $method, string $path): mixed
    {
        $matched = false;
        foreach ($this->routes as [$verb, $pattern, $handler]) {
            if (!preg_match($pattern, $path, $matches)) continue;
            $matched = true;
            if ($verb !== $method) continue;
            return $handler(array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY));
        }
        throw new HttpError($matched ? 405 : 404, $matched ? 'Tato metoda není povolena.' : 'Stránka nebyla nalezena.');
    }
}
