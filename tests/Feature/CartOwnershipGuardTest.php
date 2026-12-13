<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Product;
use App\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CartOwnershipGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('role')->default('user');
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('summary')->nullable();
            $table->text('photo')->nullable();
            $table->integer('stock')->default(20);
            $table->double('price')->default(0);
            $table->double('discount')->default(0);
            $table->timestamps();
        });

        Schema::create('carts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->double('price')->default(0);
            $table->string('status')->default('new');
            $table->integer('quantity')->default(1);
            $table->double('amount')->default(0);
            $table->integer('size')->nullable();
            $table->timestamps();
        });
    }

    private function createUser(string $email): User
    {
        return User::create([
            'name' => 'Buyer',
            'email' => $email,
            'password' => bcrypt('secret'),
            'role' => 'user',
        ]);
    }

    private function createProduct(float $price = 500, float $discount = 10, int $stock = 20): Product
    {
        return Product::create([
            'title' => 'Runner',
            'slug' => 'runner-' . uniqid(),
            'summary' => 'Shoe',
            'photo' => 'shoe.jpg',
            'stock' => $stock,
            'price' => $price,
            'discount' => $discount,
        ]);
    }

    public function test_user_cannot_delete_another_users_cart_item(): void
    {
        $owner = $this->createUser('owner-del@example.com');
        $attacker = $this->createUser('attacker-del@example.com');
        $product = $this->createProduct();

        $cart = Cart::create([
            'user_id' => $owner->id,
            'product_id' => $product->id,
            'order_id' => null,
            'price' => 450,
            'quantity' => 1,
            'amount' => 450,
        ]);

        $this->actingAs($attacker)->withSession(['user' => $attacker->id]);

        $response = $this->get(route('cart-delete', $cart->id));

        $response->assertSessionHas('error');
        $this->assertNotNull(Cart::find($cart->id));
    }

    public function test_owner_cannot_delete_cart_item_already_attached_to_order(): void
    {
        $owner = $this->createUser('ordered-del@example.com');
        $product = $this->createProduct();

        $cart = Cart::create([
            'user_id' => $owner->id,
            'product_id' => $product->id,
            'order_id' => 42,
            'price' => 450,
            'quantity' => 2,
            'amount' => 900,
        ]);

        $this->actingAs($owner)->withSession(['user' => $owner->id]);

        $response = $this->get(route('cart-delete', $cart->id));

        $response->assertSessionHas('error');
        $this->assertNotNull(Cart::find($cart->id));
    }

    public function test_user_cannot_update_another_users_cart_item(): void
    {
        $owner = $this->createUser('owner-upd@example.com');
        $attacker = $this->createUser('attacker-upd@example.com');
        $product = $this->createProduct(500, 10, 20);

        $cart = Cart::create([
            'user_id' => $owner->id,
            'product_id' => $product->id,
            'order_id' => null,
            'price' => 450,
            'quantity' => 1,
            'amount' => 450,
        ]);

        $this->actingAs($attacker)->withSession(['user' => $attacker->id]);

        $this->post(route('cart.update'), [
            'qty_id' => [0 => $cart->id],
            'quant' => [0 => 5],
        ]);

        $fresh = $cart->fresh();
        $this->assertSame(1, (int) $fresh->quantity);
        $this->assertEquals(450.0, (float) $fresh->amount);
    }

    public function test_owner_cannot_update_cart_item_already_attached_to_order(): void
    {
        $owner = $this->createUser('ordered-upd@example.com');
        $product = $this->createProduct(500, 10, 20);

        $cart = Cart::create([
            'user_id' => $owner->id,
            'product_id' => $product->id,
            'order_id' => 42,
            'price' => 450,
            'quantity' => 2,
            'amount' => 900,
        ]);

        $this->actingAs($owner)->withSession(['user' => $owner->id]);

        $this->post(route('cart.update'), [
            'qty_id' => [0 => $cart->id],
            'quant' => [0 => 7],
        ]);

        $fresh = $cart->fresh();
        $this->assertSame(2, (int) $fresh->quantity);
        $this->assertEquals(900.0, (float) $fresh->amount);
    }

    public function test_single_add_to_cart_rejects_unknown_slug_without_crash(): void
    {
        $user = $this->createUser('slug-null@example.com');
        $this->actingAs($user)->withSession(['user' => $user->id]);

        $response = $this->withoutExceptionHandling()->post(route('single-add-to-cart'), [
            'slug' => 'does-not-exist',
            'quant' => [1 => 1],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertSame(0, Cart::count());
    }

    public function test_owner_can_update_and_delete_own_open_cart_item(): void
    {
        $owner = $this->createUser('owner-ok@example.com');
        $product = $this->createProduct(500, 10, 20);

        $cart = Cart::create([
            'user_id' => $owner->id,
            'product_id' => $product->id,
            'order_id' => null,
            'price' => 450,
            'quantity' => 1,
            'amount' => 450,
        ]);

        $this->actingAs($owner)->withSession(['user' => $owner->id]);

        $updateResponse = $this->post(route('cart.update'), [
            'qty_id' => [0 => $cart->id],
            'quant' => [0 => 3],
        ]);
        $updateResponse->assertSessionHas('success');
        $fresh = $cart->fresh();
        $this->assertSame(3, (int) $fresh->quantity);
        $this->assertEquals(1350.0, (float) $fresh->amount);

        $deleteResponse = $this->get(route('cart-delete', $cart->id));
        $deleteResponse->assertSessionHas('success');
        $this->assertNull(Cart::find($cart->id));
    }
}
