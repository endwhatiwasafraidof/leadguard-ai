<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\KnowledgeItem;

final class UpdateKnowledgeItemRequest extends StoreKnowledgeItemRequest
{
    public function authorize(): bool
    {
        $item = $this->route('knowledgeItem');

        return parent::authorize() && $item instanceof KnowledgeItem
            && $item->workspace_id === $this->user()->workspace_id;
    }
}
