<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\User;
use App\Models\Order;
use App\Models\Cart;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\PostComment;
use App\Rules\MatchOldPassword;
use Hash;

class HomeController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */


    public function index(){
        return view('user.index');
    }

    public function profile(){
        $profile=Auth()->user();
        // return $profile;
        return view('user.users.profile')->with('profile',$profile);
    }

    public function profileUpdate(Request $request,$id){
        $user=User::findOrFail($id);

        // Chỉ chủ tài khoản được cập nhật hồ sơ của chính mình (chặn IDOR).
        if ((int) $user->id !== (int) auth()->id()) {
            return response()->json(['error' => 'Bạn không có quyền cập nhật thông tin của người dùng khác'], 403);
        }

        // Chỉ cho phép các trường hồ sơ an toàn; không nhận role/status/password từ client.
        $data=$request->validate([
            'name' => 'sometimes|string|max:191',
        ]);

       // Handle file upload
       if ($request->hasFile('photo')) {
        // Delete the old photo if it exists
        if ($user->photo && file_exists(public_path($user->photo))) {
            unlink(public_path($user->photo));
        }

        // Upload new photo
        $file = $request->file('photo');
        $filename = time() . '.' . $file->getClientOriginalExtension();
        $file->move(public_path('user_img'), $filename);
        $data['photo'] = 'user_img/' . $filename;
    }
    $status=$user->fill($data)->save();
    if ($status) {
        // Thông báo thành công bằng SweetAlert và chuyển hướng
        return response()->json(['success' => 'Cập nhật thành công thông tin cá nhân']);
    } else {
        // Thông báo lỗi bằng SweetAlert và chuyển hướng
        return response()->json(['error' => 'Có lỗi xảy ra khi cập nhật người dùng'], 500);
    }
    }

    // Order
    public function orderIndex(){
        $orders=Order::orderBy('id','DESC')->where('user_id',auth()->user()->id)->paginate(30);
        return view('user.order.index')->with('orders',$orders);
    }
    public function userOrderDelete($id)
    {
        $order=Order::find($id);
        if($order){
           if($order->status=="process" || $order->status=='delivered' || $order->status=='cancel'){
                return redirect()->back()->with('error','Bạn không thể xóa đơn hàng này bây giờ');
           }
           else{
                $status=$order->delete();
                if($status){
                    request()->session()->flash('success','Xóa đơn hàng thành công');
                }
                else{
                    request()->session()->flash('error','Không thể xóa đơn hàng này');
                }
                return redirect()->route('user.order.index');
           }
        }
        else{
            request()->session()->flash('error','Đơn hàng không tồn tại');
            return redirect()->back();
        }
    }

    public function orderShow($id)
    {
        $order = Order::find($id);
        $cartItems = Cart::where('order_id', $id)->get();
    
        // Retrieve all products related to the cart items
        $productIds = $cartItems->pluck('product_id')->toArray();
        $products = Product::whereIn('id', $productIds)->get();
    
        return view('user.order.show')->with([
            'order' => $order,
            'cartItems' => $cartItems,
            'products' => $products
        ]);
    }
    // Product Review
    public function productReviewIndex(){
        $reviews=ProductReview::getAllUserReview();
        return view('user.review.index')->with('reviews',$reviews);
    }

    public function productReviewEdit($id)
    {
        $review=ProductReview::find($id);
        // return $review;
        return view('user.review.edit')->with('review',$review);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function productReviewUpdate(Request $request, $id)
    {
        $review=ProductReview::find($id);
        if($review){
            $data=$request->all();
            $status=$review->fill($data)->update();
            if($status){
                request()->session()->flash('success','Cập nhật đánh giá thành công');
            }
            else{
                request()->session()->flash('error','Có lỗi xảy ra! Vui lòng thử lại!!');
            }
        }
        else{
            request()->session()->flash('error','Đánh giá không tồn tại!!');
        }

        return redirect()->route('user.productreview.index');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function productReviewDelete($id)
    {
        $review=ProductReview::find($id);
        $status=$review->delete();
        if($status){
            request()->session()->flash('success','Xóa đánh giá thành công');
        }
        else{
            request()->session()->flash('error','Có lỗi xảy ra! Vui lòng thử lại');
        }
        return redirect()->route('user.productreview.index');
    }

    public function userComment()
    {
        $comments=PostComment::getAllUserComments();
        return view('user.comment.index')->with('comments',$comments);
    }
    public function userCommentDelete($id){
        $comment=PostComment::find($id);
        if($comment){
            $status=$comment->delete();
            if($status){
                request()->session()->flash('success','Bình luận bài viết xóa thành công');
            }
            else{
                request()->session()->flash('error','Có lỗi xảy ra, vui lòng thử lại');
            }
            return back();
        }
        else{
            request()->session()->flash('error','Bình luận bài viết không tồn tại');
            return redirect()->back();
        }
    }
    public function userCommentEdit($id)
    {
        $comments=PostComment::find($id);
        if($comments){
            return view('user.comment.edit')->with('comment',$comments);
        }
        else{
            request()->session()->flash('error','Bình luận không tồn tại');
            return redirect()->back();
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function userCommentUpdate(Request $request, $id)
    {
        $comment=PostComment::find($id);
        if($comment){
            $data=$request->all();
            // return $data;
            $status=$comment->fill($data)->update();
            if($status){
                request()->session()->flash('success','Cập nhật bình luận thành công');
            }
            else{
                request()->session()->flash('error','Có lỗi xảy ra! Vui lòng thử lại!!');
            }
            return redirect()->route('user.post-comment.index');
        }
        else{
            request()->session()->flash('error','Bình luận không tồn tại');
            return redirect()->back();
        }

    }

    public function changePassword(){
        return view('user.layouts.userPasswordChange');
    }
    public function changPasswordStore(Request $request)
    {
        $request->validate([
            'current_password' => ['required', new MatchOldPassword],
            'new_password' => ['required'],
            'new_confirm_password' => ['same:new_password'],
        ]);

        User::find(auth()->user()->id)->update(['password'=> Hash::make($request->new_password)]);

        return redirect()->route('user')->with('success','Đổi mật khẩu thành công');
    }


}
