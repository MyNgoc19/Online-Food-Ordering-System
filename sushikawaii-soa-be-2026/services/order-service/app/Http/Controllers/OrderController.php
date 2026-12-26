<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\RefundStatus;
use App\Http\Requests\CancelOrderRequest;
use App\Http\Requests\CouponPreviewRequest;
use App\Http\Requests\PaymentResultRequest;
use App\Http\Requests\RefundResultRequest;
use App\Http\Requests\StoreOrderRequest;
use App\Services\OrderService;
use App\Services\OrderFlowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly OrderFlowService $flow, // đặt hàng / thanh toán / hủy
    ) {}

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $customerId = (string) $request->user()->id;
        $result = $this->flow->placeOrder($request->validated(), $customerId);

        return $this->successResponse('Order created successfully.', $result, 201);
    }

    public function index(Request $request): JsonResponse
    {
        $customerId = (string) $request->user()->id;
        $orders = $this->orderService->getCustomerOrders($customerId);

        return $this->successResponse('Orders retrieved successfully.', $orders);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $customerId = (string) $request->user()->id;
        $order = $this->orderService->getCustomerOrder($customerId, $id);

        return $this->successResponse('Order retrieved successfully.', $order);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $validationRules = [
            'delivery_address' => ['sometimes', 'string', 'max:1000'],
            'recipient_name' => ['sometimes', 'string', 'max:150'],
            'recipient_phone' => ['sometimes', 'string', 'max:20'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
        $data = $request->validate($validationRules);
        $customerId = (string) $request->user()->id;
        $order = $this->orderService->updateCustomerOrder($customerId, $id, $data);

        return $this->successResponse('Order updated successfully.', $order);
    }

    public function cancel(CancelOrderRequest $request, string $id): JsonResponse
    {
        $customerId = (string) $request->user()->id;
        $result = $this->flow->cancelByCustomer($customerId, $id, $request->validated('reason'));

        return $this->successResponse('Cancellation request processed.', $result);
    }

    public function setStatus(Request $request, string $id): JsonResponse
    {
        $validationRules = [
            'status' => ['required', Rule::in(OrderStatus::transitionValues())],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
        $data = $request->validate($validationRules);
        $orderStatus = OrderStatus::from($data['status']);

        $result = match ($orderStatus) {
            OrderStatus::Cancelled => $this->flow->cancelByRestaurant($id, $data['reason'] ?? null), // chạy bù trừ
            OrderStatus::Ready => $this->orderService->markOrderReady($id),                          // tạo vận đơn GHN
            default => $this->orderService->updateOrderStatus($id, $orderStatus),
        };

        return $this->successResponse('Order status updated successfully.', $result);
    }

    public function paymentResult(PaymentResultRequest $request): JsonResponse
    {
        $result = $this->flow->onPaymentResult($request->validated());

        return $this->successResponse('Payment result processed.', $result);
    }

    public function refundResult(RefundResultRequest $request): JsonResponse
    {
        $data = $request->validated();
        $refundStatus = RefundStatus::from($data['status']);
        $order = $this->orderService->synchronizeRefundResult(
            $data['order_id'],
            $data['refund_ref'],
            $refundStatus
        );

        return $this->successResponse('Refund result synchronized.', $order);
    }

    public function refundStatus(Request $request, string $id): JsonResponse
    {
        $customerId = (string) $request->user()->id;
        $refundStatus = $this->orderService->getRefundStatus($customerId, $id);

        return $this->successResponse('Refund status retrieved successfully.', $refundStatus);
    }

    public function cart(Request $request): JsonResponse
    {
        $customerId = (string) $request->user()->id;
        $cartItems = $this->orderService->getCart($customerId);

        return $this->successResponse('Cart retrieved successfully.', $cartItems);
    }

    public function addCartItem(Request $request): JsonResponse
    {
        $validationRules = [
            'menu_item_id' => ['required', 'integer', 'min:1'], // id món bên restaurant-service
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ];
        $data = $request->validate($validationRules);
        $customerId = (string) $request->user()->id;
        $cartItem = $this->orderService->addCartItem($customerId, $data);

        return $this->successResponse('Cart item saved successfully.', $cartItem, 201);
    }

    public function updateCartItem(Request $request, string $id): JsonResponse
    {
        $validationRules = [
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ];
        $data = $request->validate($validationRules);
        $customerId = (string) $request->user()->id;
        $cartItem = $this->orderService->updateCartItem(
            $customerId,
            $id,
            (int) $data['quantity']
        );

        return $this->successResponse('Cart item updated successfully.', $cartItem);
    }

    public function deleteCartItem(Request $request, string $id): JsonResponse
    {
        $customerId = (string) $request->user()->id;
        $this->orderService->deleteCartItem($customerId, $id);

        return $this->successResponse('Cart item deleted successfully.');
    }

    public function addresses(Request $request): JsonResponse
    {
        $customerId = (string) $request->user()->id;
        $addresses = $this->orderService->getAddresses($customerId);

        return $this->successResponse('Addresses retrieved successfully.', $addresses);
    }

    public function saveAddress(Request $request): JsonResponse
    {
        $validationRules = [
            'label' => ['nullable', 'string', 'max:100'],
            'recipient_name' => ['required', 'string', 'max:150'],
            'recipient_phone' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string', 'max:1000'],
            'is_default' => ['sometimes', 'boolean'],
        ];
        $data = $request->validate($validationRules);
        $customerId = (string) $request->user()->id;
        $address = $this->orderService->saveAddress($customerId, $data);

        return $this->successResponse('Address saved successfully.', $address, 201);
    }

    public function updateAddress(Request $request, string $id): JsonResponse
    {
        $validationRules = [
            'label' => ['sometimes', 'nullable', 'string', 'max:100'],
            'recipient_name' => ['sometimes', 'string', 'max:150'],
            'recipient_phone' => ['sometimes', 'string', 'max:20'],
            'address' => ['sometimes', 'string', 'max:1000'],
            'is_default' => ['sometimes', 'boolean'],
        ];
        $data = $request->validate($validationRules);
        $customerId = (string) $request->user()->id;
        $address = $this->orderService->updateAddress(
            $customerId,
            $id,
            $data
        );

        return $this->successResponse('Address updated successfully.', $address);
    }

    public function deleteAddress(Request $request, string $id): JsonResponse
    {
        $customerId = (string) $request->user()->id;
        $this->orderService->deleteAddress($customerId, $id);

        return $this->successResponse('Address deleted successfully.');
    }

    public function validateCoupon(CouponPreviewRequest $request): JsonResponse
    {
        $data = $request->validated();
        $coupon = $this->orderService->previewCoupon(
            $data['code'],
            $data['items'],
            (string) $request->user()->id
        );

        return $this->successResponse('Coupon validated successfully.', $coupon);
    }

    // POST /api/internal/orders/delivery-status { order_id, delivery_status } – GHN giao xong → COMPLETED
    public function deliveryStatus(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'uuid'],
            'delivery_status' => ['required', 'string', 'max:30'],
        ]);

        return $this->successResponse('Delivery status received.', $this->orderService->handleDeliveryStatus($data));
    }
}
