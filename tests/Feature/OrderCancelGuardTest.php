<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderCancelGuardTest extends TestCase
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
            $table->integer('stock')->default(0);
            $table->double('price')->default(0);
            $table->double('discount')->default(0);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('order_number')->unique();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->double('sub_total')->default(0);
            $table->unsignedBigInteger('shipping_id')->nullable();
            $table->double('coupon')->nullable();
            $table->double('total_amount')->default(0);
            $table->integer('quantity')->default(1);
            $table->string('payment_method')->default('cod');
            $table->string('payment_status')->default('unpaid');
            $table->string('status')->default('new');
            $table->string('first_name')->default('Minh');
            $table->string('last_name')->default('Le');
            $table->string('email')->default('minh@example.com');
            $table->string('phone')->default('0900000000');
            $table->string('country')->default('VN');
            $table->text('address1')->default('123 Le Loi');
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

    private function createOrderWithCart(User $user, string $status, int $stock = 10, int $qty = 3): array
    {
        $product = Product::create([
            'title' => 'Running Shoe',
            'slug' => 'running-shoe-' . uniqid(),
            'summary' => 'Shoe',
            'photo' => 'shoe.jpg',
            'stock' => $stock,
            'price' => 500,
            'discount' => 0,
        ]);

        $order = Order::create([
            'order_number' => 'ORD-' . uniqid(),
            'user_id' => $user->id,
            'sub_total' => 500 * $qty,
            'total_amount' => 500 * $qty,
            'quantity' => $qty,
            'status' => $status,
        ]);

        Cart::create([
            'product_id' => $product->id,
            'order_id' => $order->id,
            'user_id' => $user->id,
            'price' => 500,
            'quantity' => $qty,
            'amount' => 500 * $qty,
        ]);

        return [$product, $order];
    }

    public function test_delivered_order_cannot_inflate_stock_on_cancel(): void
    {
        $user = $this->createUser('delivered@example.com');
        [$product, $order] = $this->createOrderWithCart($user, 'delivered', 10, 3);

        $this->actingAs($user)->withSession(['user' => $user->id]);

        $response = $this->post(route('order.cancel', $order->id));

        $response->assertSessionHas('error');
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame(10, (int) $product->fresh()->stock);
    }

    public function test_already_canceled_order_cannot_restore_stock_twice(): void
    {
        $user = $this->createUser('canceled@example.com');
        [$product, $order] = $this->createOrderWithCart($user, 'cancel', 10, 4);

        $this->actingAs($user)->withSession(['user' => $user->id]);

        $response = $this->post(route('order.cancel', $order->id));

        $response->assertSessionHas('error');
        $this->assertSame('cancel', $order->fresh()->status);
        $this->assertSame(10, (int) $product->fresh()->stock);
    }

    public function test_user_cannot_cancel_another_users_order(): void
    {
        $owner = $this->createUser('owner@example.com');
        $attacker = $this->createUser('attacker@example.com');
        [$product, $order] = $this->createOrderWithCart($owner, 'new', 10, 2);

        $this->actingAs($attacker)->withSession(['user' => $attacker->id]);

        $response = $this->post(route('order.cancel', $order->id));

        $response->assertSessionHas('error');
        $this->assertSame('new', $order->fresh()->status);
        $this->assertSame(10, (int) $product->fresh()->stock);
    }

    public function test_owner_can_cancel_new_order_and_restore_stock_once(): void
    {
        $user = $this->createUser('owner-ok@example.com');
        [$product, $order] = $this->createOrderWithCart($user, 'new', 10, 3);

        $this->actingAs($user)->withSession(['user' => $user->id]);

        $first = $this->post(route('order.cancel', $order->id));
        $first->assertSessionHas('success');
        $this->assertSame('cancel', $order->fresh()->status);
        $this->assertSame(13, (int) $product->fresh()->stock);

        $second = $this->post(route('order.cancel', $order->id));
        $second->assertSessionHas('error');
        $this->assertSame(13, (int) $product->fresh()->stock);
    }
}
