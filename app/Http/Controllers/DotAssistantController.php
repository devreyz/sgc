<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\DotAssistant\DotContext;
use App\Services\DotAssistant\DotSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class DotAssistantController extends Controller
{
    public function __invoke(Request $request, Tenant $tenant, DotSession $session)
    {
        abort_unless($tenant->active && $request->expectsJson(), 403);
        $data = $request->validate([
            'scope' => 'required|string|size:64', 'command' => 'nullable|string|max:360', 'page' => 'nullable|string|max:150',
            'mode' => 'required|in:open,ask,clear,confirm,cancel,choose,date,manual,correct,status',
            'confirmation_id' => 'nullable|uuid', 'confirmation_code' => 'nullable|string|max:16',
            'token' => 'nullable|uuid', 'value' => 'nullable|integer|min:0', 'project' => 'nullable|integer|min:0', 'table' => 'nullable|integer|min:1',
            'date' => 'nullable|date_format:Y-m-d', 'manual' => 'sometimes|array:associate_id,product_id,project_demand_id,quantity,delivery_date,quality_grade,notes',
            'manual.associate_id' => 'required_with:manual|integer|min:1', 'manual.product_id' => 'required_with:manual|integer|min:1',
            'manual.project_demand_id' => 'nullable|integer|min:1', 'manual.quantity' => 'required_with:manual|numeric|min:0.001|decimal:0,4',
            'manual.delivery_date' => 'required_with:manual|date_format:Y-m-d', 'manual.quality_grade' => 'nullable|string|max:50', 'manual.notes' => 'nullable|string|max:1000',
        ]);
        $ctx = new DotContext($request, $tenant);
        try {
            $result = Cache::lock('dot-lock:'.$ctx->key, 60)->block(3, fn () => $session->handle($ctx, $data));
        } catch (ValidationException $exception) {
            $result = ['type' => 'error', 'message' => collect($exception->errors())->flatten()->first()];
        } catch (HttpExceptionInterface $exception) {
            if (! in_array($exception->getStatusCode(), [409, 422])) {
                throw $exception;
            }
            $result = ['type' => 'error', 'message' => $exception->getMessage() ?: 'Confira os dados e tente novamente.'];
        }

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}
