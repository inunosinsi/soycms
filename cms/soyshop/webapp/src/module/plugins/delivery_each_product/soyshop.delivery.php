<?php

/**
 * 商品ごとの送料設定に対応した配送モジュールクラス
 */
class DeliveryEachProductModule extends SOYShopDelivery{

	/**
	 * 配送方法選択時の処理（送料モジュールの追加および配送日時属性の登録）
	 *
	 * @param CartLogic $cart カートロジックインスタンス
	 * @return void
	 */
	function onSelect(CartLogic $cart){
		$module = new SOYShop_ItemModule();
		$module->setId("delivery_each_product");
		$module->setName("送料");
		$module->setType("delivery_module");	//typeを指定しておくといいことがある
		$module->setPrice($this->getPrice());
		$cart->addModule($module);

		//属性の登録
		$cart->setOrderAttribute("delivery_each_product", MessageManager::get("METHOD_DELIVERY"), $this->getName());

		//お届け日の指定を利用するか？
		SOY2::import("module.plugins.delivery_normal.util.DeliveryNormalUtil");
		$config = DeliveryNormalUtil::getDeliveryDateConfig();
		if(isset($config["use_delivery_date"]) && $config["use_delivery_date"] == 1){
			if(isset($_POST["delivery_date"]) && strlen($_POST["delivery_date"]) > 0){

				$date = $_POST["delivery_date"];
				if(strlen($date) > 9){
					$cart->setOrderAttribute("delivery_each_product.date", "お届け日", $date);
				}else{
					$cart->setOrderAttribute("delivery_each_product.date", "お届け日", "指定なし");
				}
			}
		}

		//配達時間帯の指定を利用するか？
		$useDeliveryTime = DeliveryNormalUtil::getUseDeliveryTimeConfig();
		if($useDeliveryTime["use"] == 1){

			if(isset($_POST["delivery_time"]) && strlen($_POST["delivery_time"]) > 0){
				$time = $_POST["delivery_time"];
				if(defined("SOYSHOP_IS_MOBILE") && defined("SOYSHOP_MOBILE_CHARSET") && SOYSHOP_MOBILE_CHARSET == "Shift_JIS"){
					$time = mb_convert_encoding($time, "UTF-8", "SJIS");
				}
				$cart->setOrderAttribute("delivery_each_product.time", MessageManager::get("DELIVERY_TIME"), $time);
			}else{
				$cart->setOrderAttribute("delivery_each_product.time", MessageManager::get("DELIVERY_TIME"), MessageManager::get("UNSPECIFIED"));
			}
		}
	}

	/**
	 * 配送方法の表示名を取得する
	 *
	 * @return string 配送方法名
	 */
	function getName(){
		return "宅配便";
	}

	/**
	 * カート画面に表示する配送説明・指定フォームのHTMLを取得する
	 *
	 * @return string フォームHTML
	 */
	function getDescription(){
		SOY2::import("module.plugins.delivery_normal.cart.DeliveryNormalCartPage");
		$form = SOY2HTMLFactory::createInstance("DeliveryNormalCartPage");
		$form->setConfigObj($this);
		$form->setCart($this->getCart());
		$form->execute();
		return $form->getObject();
	}

	/**
	 * カート内の商品およびお届け先地域に基づいて合計送料を計算する
	 *
	 * @return int 合計送料
	 */
	function getPrice(){
		$price = 0;

		if($this->getCart() instanceof CartLogic){
			$address = $this->getCart()->getAddress();
			$itemOrders = $this->getCart()->getItems();
		}else{
			return $price;
		}

		SOY2::import("module.plugins./delivery_each_product.util.DeliveryEachProductUtil");

		/** @var SOYShop_ItemOrder $itemOrder */
		foreach($itemOrders as $itemOrder){
			if(!isset($address["area"])) continue;
			/** @var array<string, int|string> $prices */
			$prices = soy2_unserialize((string)DeliveryEachProductUtil::get($itemOrder->getItemId(), DeliveryEachProductUtil::MODE_FEE));
			if(!is_array($prices) || !isset($prices[$address["area"]])) continue;

			if(DeliveryEachProductUtil::get($itemOrder->getItemId(), DeliveryEachProductUtil::MODE_DOUBLING) === 1){
				$price += ((int)$prices[$address["area"]] * $itemOrder->getItemCount());
			}else{
				$price += (int)$prices[$address["area"]];
			}
		}

		return $price;
	}
}
SOYShopPlugin::extension("soyshop.delivery", "delivery_each_product", "DeliveryEachProductModule");
