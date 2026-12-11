<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\KnowledgeBase\DeleteKnowledgeItemAction;
use App\Actions\KnowledgeBase\ListKnowledgeItemsAction;
use App\Actions\KnowledgeBase\SaveKnowledgeItemAction;
use App\Http\Requests\KnowledgeBaseRequest;
use App\Http\Requests\StoreKnowledgeItemRequest;
use App\Http\Requests\UpdateKnowledgeItemRequest;
use App\Http\Requests\WorkspaceRequest;
use App\Models\KnowledgeItem;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class KnowledgeItemController extends Controller
{
    public function index(KnowledgeBaseRequest $request, ListKnowledgeItemsAction $action): Response
    {
        return Inertia::render('KnowledgeBase/Index', [
            'items' => $action->execute($request->user(), $request->validated('category')),
            'filters' => ['category' => $request->validated('category')],
        ]);
    }

    public function store(StoreKnowledgeItemRequest $request, SaveKnowledgeItemAction $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return back(303)->with('success', 'Элемент базы знаний добавлен.');
    }

    public function update(UpdateKnowledgeItemRequest $request, KnowledgeItem $knowledgeItem, SaveKnowledgeItemAction $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated(), $knowledgeItem);

        return back(303)->with('success', 'Элемент базы знаний сохранён.');
    }

    public function destroy(WorkspaceRequest $request, KnowledgeItem $knowledgeItem, DeleteKnowledgeItemAction $action): RedirectResponse
    {
        $action->execute($request->user(), $knowledgeItem);

        return back(303)->with('success', 'Элемент базы знаний удалён.');
    }
}
