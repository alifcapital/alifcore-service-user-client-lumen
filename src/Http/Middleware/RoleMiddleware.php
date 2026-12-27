<?php namespace AlifCapital\UserServiceClient\Http\Middleware;


use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

use AlifCapital\UserServiceClient\Traits\ApiResponse;

class RoleMiddleware
{
    use ApiResponse;

    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure $next
     * @param mixed ...$accessRoles
     * @return mixed
     */
    public function handle(Request $request, Closure $next, ...$accessRoles)
    {
        $user = auth()->user();
        if (! $user || ! method_exists($user, 'getRoles')) {
            return $this->errorResponse(Response::HTTP_UNAUTHORIZED, Response::$statusTexts[Response::HTTP_UNAUTHORIZED]);
        }

        $userRoles = array_filter((array) $user->getRoles(), 'is_string');
        $arrIntersect = array_intersect($accessRoles, $userRoles);
        if(count($arrIntersect) <= 0){
            return $this->errorResponse(Response::HTTP_FORBIDDEN, Response::$statusTexts[Response::HTTP_FORBIDDEN]);
        }
        return $next($request);
    }
}
