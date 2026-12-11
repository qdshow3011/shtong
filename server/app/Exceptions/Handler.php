<?php

namespace App\Exceptions;

use App\Helpers\ApiResponse;
use App\Services\Plugin\InterceptResponseException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Support\Arr;
use Illuminate\View\ViewException;
use Throwable;

class Handler extends ExceptionHandler
{
    use ApiResponse;

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        ApiException::class,
        InterceptResponseException::class
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'password',
        'password_confirmation',
    ];

    /**
     * Report or log an exception.
     *
     * @param  \Throwable  $exception
     * @return void
     *
     * @throws \Throwable
     */
    public function report(Throwable $exception)
    {
        parent::report($exception);
    }

    /**
     * Render an exception into an HTTP response.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Throwable  $exception
     * @return \Symfony\Component\HttpFoundation\Response
     *
     * @throws \Throwable
     */
    public function render($request, Throwable $exception)
    {
        if ($exception instanceof ViewException) {
            // 视图渲染失败（如模板文件缺失）：API/异步请求仍返回 JSON；
            // 浏览器直接打开页面时返回可读的中文 HTML 错误页，绝不能把原始
            // JSON 文本（中文会被转成 \uXXXX）直接抛给用户当成乱码看。
            // 这里用内联 HTML 而不用 errors.500 视图，避免错误页自身再依赖视图解析。
            if ($request->expectsJson() || $request->is('api/*')) {
                return $this->fail([500, '主题渲染失败。如更新主题，参数可能发生变化请重新配置主题后再试。']);
            }
            $msg = e('主题渲染失败。如更新主题，参数可能发生变化请重新配置主题后再试。');
            return response(
                '<!doctype html><html lang="zh-CN"><head><meta charset="UTF-8">'
                . '<meta name="viewport" content="width=device-width,initial-scale=1">'
                . '<title>页面出错 - BestHubs</title>'
                . '<style>body{font-family:system-ui,sans-serif;margin:40px;color:#222}'
                . 'h1{font-size:20px}.m{color:#666;line-height:1.8}</style></head><body>'
                . '<h1>页面暂时无法打开</h1>'
                . '<p class="m">' . $msg . '</p>'
                . '<p class="m">请刷新页面重试；如反复出现，请联系管理员检查后台模板文件是否完整。</p>'
                . '</body></html>',
                500
            )->header('Content-Type', 'text/html; charset=utf-8');
        }
        // ApiException主动抛出错误
        if ($exception instanceof ApiException) {
            $code = $exception->getCode();
            $message = $exception->getMessage();
            $errors = $exception->errors();
            return $this->fail([$code, $message],null,$errors);
        }
        return parent::render($request, $exception);
    }

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        $this->renderable(function (InterceptResponseException $e) {
            return $e->getResponse();
        });
    }

    protected function convertExceptionToArray(Throwable $e)
    {
        return config('app.debug') ? [
            'message' => $e->getMessage(),
            'exception' => get_class($e),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => collect($e->getTrace())->map(function ($trace) {
                return Arr::except($trace, ['args']);
            })->all(),
        ] : [
            'message' => $this->isHttpException($e) ? $e->getMessage() : __("Uh-oh, we've had some problems, we're working on it."),
        ];
    }
}
