<?php
declare(strict_types=1);
namespace App\Core;
final class Router
{
    private array $routes = ['GET'=>[], 'POST'=>[]];
    private array $patterns = ['GET'=>[], 'POST'=>[]];
    public function get(string $path, callable|array $handler): void { $this->routes['GET'][$path]=$handler; }
    public function post(string $path, callable|array $handler): void { $this->routes['POST'][$path]=$handler; }
    public function getPattern(string $regex, callable|array $handler): void { $this->patterns['GET'][]=[$regex,$handler]; }
    public function postPattern(string $regex, callable|array $handler): void { $this->patterns['POST'][]=[$regex,$handler]; }
    public function dispatch(string $method,string $uri): void
    {
        $path=parse_url($uri,PHP_URL_PATH)?:'/'; $handler=$this->routes[$method][$path]??null; $matches=[];
        if(!$handler){foreach($this->patterns[$method]??[] as [$regex,$candidate]){if(preg_match($regex,$path,$matches)){ $handler=$candidate; break; }}}
        if(!$handler){http_response_code(404);echo '404 - Página no encontrada';return;}
        if(is_array($handler)){[$class,$action]=$handler;$instance=new $class();if($matches){$args=array_values(array_slice($matches,1));$instance->$action(...$args);}else{$instance->$action();}return;}
        $handler(...array_values(array_slice($matches,1)));
    }
}
