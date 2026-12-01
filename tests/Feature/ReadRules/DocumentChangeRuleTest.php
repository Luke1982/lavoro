<?php

namespace Tests\Feature\ReadRules;

use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * Changing or removing one document takes the right to do so and seeing the
 * document (DocumentPolicy::update, delete): the right alone used to reach any
 * document by its id, on records this person cannot open.
 */
class DocumentChangeRuleTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function documentOnAWerkbon(?User $executing = null): Document
    {
        $order = ServiceOrder::factory()->create(['customer_id' => Customer::factory()->create()->id]);

        if ($executing) {
            $order->syncExecutingUsers([$executing->id]);
        }

        $path = 'uploaded/serviceorder/' . $order->id . '/handleiding.pdf';
        Storage::disk('public')->put($path, '%PDF-1.4');
        $document = Document::create(['name' => 'Handleiding.pdf', 'path' => $path]);
        $order->documents()->attach($document->id, ['internal' => false]);

        return $document;
    }

    public function test_a_document_out_of_sight_is_neither_changed_nor_removed(): void
    {
        $monteur = $this->userWithPermissions('serviceorder.read_own', 'document.see', 'document.update', 'document.delete');
        $document = $this->documentOnAWerkbon();
        $category = DocumentCategory::create(['name' => 'Tekeningen']);

        $this->actingAs($monteur)->putJson('/documents/' . $document->id, ['title' => 'Weg', 'document_category_id' => $category->id])
            ->assertForbidden();
        $this->actingAs($monteur)->deleteJson('/documents/' . $document->id)->assertForbidden();

        $this->assertModelExists($document);
        $this->assertNull($document->fresh()->document_category_id);
        Storage::disk('public')->assertExists($document->path);
    }

    public function test_a_document_in_sight_is_changed_and_removed_with_the_rights(): void
    {
        $monteur = $this->userWithPermissions('serviceorder.read_own', 'document.see', 'document.update', 'document.delete');
        $document = $this->documentOnAWerkbon($monteur);
        $category = DocumentCategory::create(['name' => 'Tekeningen']);

        $this->actingAs($monteur)->from('/')->put('/documents/' . $document->id, ['document_category_id' => $category->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($category->id, $document->fresh()->document_category_id);

        $this->actingAs($monteur)->from('/')->delete('/documents/' . $document->id)->assertSessionHasNoErrors();
        $this->assertModelMissing($document);
    }

    public function test_seeing_the_document_without_the_rights_changes_nothing(): void
    {
        $monteur = $this->userWithPermissions('serviceorder.read_own', 'document.see');
        $document = $this->documentOnAWerkbon($monteur);
        $category = DocumentCategory::create(['name' => 'Tekeningen']);

        $this->actingAs($monteur)->putJson('/documents/' . $document->id, ['document_category_id' => $category->id])->assertForbidden();
        $this->actingAs($monteur)->deleteJson('/documents/' . $document->id)->assertForbidden();
        $this->actingAs($monteur)->deleteJson('/documents/bulk', ['ids' => [$document->id]])->assertForbidden();

        $this->assertModelExists($document);
        $this->assertNull($document->fresh()->document_category_id);
    }
}
