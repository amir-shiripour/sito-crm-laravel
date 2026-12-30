<?php

namespace Modules\Market\App\Livewire\Web;

use Livewire\Component;
use Illuminate\Support\Facades\Session;

class AddToCartButton extends Component
{
    public $variantId;
    public $vendorProductId;
    public $quantityInCart = 0;
    public array $t = []; // Property to accept the theme array

    protected $listeners = ['cartUpdated' => 'checkCart'];

    public bool $hasCartLimit = false;
    public ?string $productSlug = null;
    public int $quantityStep = 1;
    public int $cartonFactor = 1;
    public bool $isCartonOnly = false;

    public function mount($variantId, $vendorProductId, $t = [])
    {
        $this->variantId = $variantId;
        $this->vendorProductId = $vendorProductId;
        $this->t = $t;

        $vp = \Modules\Market\Entities\VendorProduct::with('variant.masterProduct')->find($vendorProductId);
        if ($vp) {
            if ($vp->cart_amount_step > 0 && $vp->purchase_step > 0) {
                $this->hasCartLimit = true;
            }
            $variant = $vp->variant;
            if ($variant && $variant->masterProduct) {
                $this->productSlug = $variant->masterProduct->slug;
            }
            $meta = \Modules\Market\App\Support\CartonStockHelper::metaForVendorProduct($vp);
            $this->cartonFactor = $meta['factor'];
            $this->quantityStep = $meta['step'];
            $this->isCartonOnly = $meta['is_carton_only'];
        }

        $this->checkCart();
    }

    public function checkCart()
    {
        $cart = Session::get('market_cart', []);
        $cartKey = $this->variantId . '_' . $this->vendorProductId;

        if (isset($cart[$cartKey])) {
            $this->quantityInCart = $cart[$cartKey]['quantity'];
        } else {
            $this->quantityInCart = 0;
        }
    }

    public function addToCart()
    {
        $this->dispatch('addToCart', variantId: $this->variantId, vendorProductId: $this->vendorProductId, quantity: $this->quantityStep);
    }

    public function increment()
    {
        $this->dispatch('updateQuantity', cartKey: $this->getCartKey(), newQuantity: $this->quantityInCart + $this->quantityStep);
    }

    public function decrement()
    {
        if ($this->quantityInCart > 0) {
            $this->dispatch('updateQuantity', cartKey: $this->getCartKey(), newQuantity: max(0, $this->quantityInCart - $this->quantityStep));
        }
    }

    private function getCartKey()
    {
        return $this->variantId . '_' . $this->vendorProductId;
    }

    public function render()
    {
        return view('market::livewire.web.add-to-cart-button');
    }
}
