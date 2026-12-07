<?php

class InquiryLogic extends SOY2LogicBase{

	const MODE_MAIL = 0;
	const MODE_SHOP = 1;

	private $dao;
	private $form;

    /**
     * カラム→問い合わせ本文作成
     */
    function getInquiryBody(SOYInquiry_Inquiry $inquiry, array $columns, bool $useMailBody=false){

    	$body = array();

    	$maxLabelWidth = 0;
    	$labels = array();
    	$values = array();

    	foreach($columns as $i => $column){
			//保存しない項目は飛ばす
			if($column->getNoPersistent()) continue;

    		$column->setInquiry($inquiry);

    		$id = $column->getId();
			if($useMailBody){	//HTMLタグを除きたいが念の為に、メール送信時のみに限定する
				$label = strip_tags($column->getLabel());
			}else{
				$label = $column->getLabel();
			}


			//連番の場合
			if($column->getType() == "SerialNumber"){
				SOY2::import("util.SOYInquiryUtil");
				$value = SOYInquiryUtil::buildSerialNumber(soy2_unserialize((string)$column->getConfig()));
			}else{
				$value = ($useMailBody) ? $column->getColumn(new SOYInquiry_Form())->getMailText() : $column->getContent();
			}

    		//改行が含まれる場合は空白をあける
    		if(strpos($value,"\n") !== false){
    			$label = "\n" . $label;
    			$value = "\n" . $value."\n";
    		}

    		$labels[$id] = $label;
    		$values[$id] = $value;

    		$maxLabelWidth = max(mb_strwidth($label), $maxLabelWidth);

			//記事名 [SOY CMSブログ連携]の場合は次の行で確認用のURLを挿入
			if($useMailBody && $column->getType() == "SOYCMSBlogEntry"){
				SOY2::import("util.SOYInquiryUtil");
				$blogEntryUrl = SOYInquiryUtil::getBlogEntryUrlByInquiryId($inquiry->getId());
				if(strlen($blogEntryUrl)){
					$labels[$id . "_url"] = "記事のURL";
					$values[$id . "_url"] = $blogEntryUrl;

					$maxLabelWidth = max(mb_strwidth($labels[$id . "_url"]), $maxLabelWidth);
				}
			}
    	}

    	if($useMailBody){
    		$confirmMail = $this->form->getConfigObject()->getConfirmMail();
    		$label = $confirmMail["trackingnumberLabel"];
    		$body[] = $label.str_repeat(" ", max(0, $maxLabelWidth - mb_strwidth($label))) . ": ".$inquiry->getTrackingNumber();
    		$label = $confirmMail["inquiryDateLabel"];
    		$body[] = $label.str_repeat(" ", max(0, $maxLabelWidth - mb_strwidth($label))) . ": ".date("Y-m-d H:i:s",$inquiry->getCreateDate());
    	}

    	foreach($labels as $id => $label){
    		$body[] = $label.str_repeat(" ", max(0, $maxLabelWidth - mb_strwidth($label))) . ": ".$values[$id];
    	}

    	return implode("\n",$body);
    }

    /**
     * 問い合わせメール本文作成
     */
    function getInquiryMailBody(SOYInquiry_Inquiry $inquiry, array $columns){
    	return $this->getInquiryBody($inquiry,$columns,true);
    }

    /**
     * 問い合わせ追加
     *
     * @return SOYInquiry_Inquiry
     */
    function addInquiry(int $formId){

    	$inquiryDao = $this->getDAO();
    	$inquiry = new SOYInquiry_Inquiry();

    	$inquiry->setFormId($formId);
		$inquiry->setIpAddress($_SERVER['REMOTE_ADDR']);
    	$inquiry->setCreateDate(time());

    	$id = $inquiryDao->insert($inquiry);
    	$inquiry->setId($id);

		// GETでentry_idがあれば、soyinquiry_entry_relationに登録しておく
		$entryId = SOYInquiryUtil::getParameter("entry_id");
		if(is_numeric($entryId)){
			$relDao = SOY2DAOFactory::create("SOYInquiry_EntryRelationDAO");
			$rel = new SOYInquiry_EntryRelation();
			$rel->setInquiryId($id);
			$rel->setEntryId($entryId);

			$siteId = SOYInquiryUtil::getParameter("site_id");
			if(is_numeric($siteId)) $rel->setSiteId($siteId);

			$pageId = SOYInquiryUtil::getParameter("page_id");
			if(is_numeric($pageId)) $rel->setPageId($pageId);

			try{
				$relDao->insert($rel);
			}catch(Exception $e){
				//
			}
		}
		//セッションのクリア
		SOYInquiryUtil::clearParameters();

    	return $inquiry;

    }

    /**
     * 問い合わせ情報を更新
     */
    function updateInquiry(SOYInquiry_Inquiry $inquiry, string $body, array $data, string $url){
		$inquiryDao = $this->getDAO();

    	$inquiry->setContent($body);
    	$inquiry->setData(serialize($data));
    	$inquiry->setFormUrl($url);

    	//問い合わせ番号生成->保存
    	if(is_null($inquiry->getTrackingNumber()))$inquiry->setTrackingNumber($this->getTrackingNumber($inquiry));

    	$inquiryDao->update($inquiry);
    	return true;
    }

    /**
     * 未読問い合わせを数える
     * @return number
     */
    function countUnreadInquiryByFormId(int $formId){
    	return $this->getDAO()->countUnreadInquiryByFormId($formId);
    }

    /**
     * フラグ別の問い合わせを数える
     * @return number
     */
    function countInquiryByFormIdByFlag(int $formId, int $flag){
    	return $this->getDAO()->countInquiryByFormIdByFlag($formId, $flag);
    }

    /**
     * 問い合わせを数える（削除分を除く）
     * @return number
     */
    function countUndeletedInquiryByFormId(int $formId){
    	return $this->getDAO()->countUndeletedInquiryByFormId($formId);
    }

    /**
     * DAO取得
     */
    function getDAO(){
    	if(!$this->dao)$this->dao = SOY2DAOFactory::create("SOYInquiry_InquiryDAO");
    	return $this->dao;
    }


    /**
     * onSend
     */
    function invokeOnSend(SOYInquiry_Inquiry $inquiry, array $columns){
    	foreach($columns as $column){
			$obj = $column->getColumn($this->form);
			$obj->onSend($inquiry);
		}

		self::_updateToSOYMail($columns);
		self::_updateToSOYShop($columns);
    }

    /**
     * CSV用のデータを作成
     *
     * @return array
     */
    function buildCSVData(SOYInquiry_Inquiry $inquiry, array $columns){

		$res = array();

		foreach($columns as $column){
			//NoPersistentは無視して全項目を保存する
			$id = $column->getId();
			$column->setInquiry($inquiry);
			$res[$id] = $column->getContent();
		}

		return $res;
    }

    /**
     * SOYMailと同期して更新する
     */
    private function _updateToSOYMail(array $columns){
		list($sql, $binds) = self::_buildQueryAndBinds($columns, self::MODE_MAIL);
		if(!strlen($sql)) return;

		//DSNの書き換え
		if(defined("SOYMAIL_DSN")){
			$old = SOY2DAOConfig::Dsn(SOYMAIL_DSN);
			try{
	    		$dao = new SOY2DAO();
	    		$dao->executeUpdateQuery($sql,$binds);
			}catch(Exception $e){
				//
			}

			SOY2DAOConfig::Dsn($old);
		}
    }

    /**
     * SOYShopと同期する
     */
    private function _updateToSOYShop(array $columns){
		list($sql, $binds) = self::_buildQueryAndBinds($columns, self::MODE_SHOP);
		if(!strlen($sql)) return;

		if(defined("SOYINQUERY_SOYSHOP_CONNECT_SITE_ID") && strlen(SOYINQUERY_SOYSHOP_CONNECT_SITE_ID)){
			SOY2Logic::createInstance("logic.SOYShopConnectLogic")->setSOYShopSiteIdConstant();

			//ここからSOY Shopの顧客名簿に値を放り込む作業
			$old = SOYInquiryUtil::switchSOYShopConfig(SOYSHOP_SITE_ID);
			
			try{
	    		$dao = new SOY2DAO();
	    		$dao->executeUpdateQuery($sql, $binds);
			}catch(Exception $e){
				//
			}

			//パスワードの登録
			SOY2::import("util.SOYShopPluginUtil");
			if(SOYShopPluginUtil::checkIsActive("generate_password")){	//パスワードの自動生成　後ほどパスワードをメールで通知する
				$mailAddress = "";
				foreach($binds as $bind){
					if(preg_match('/^([a-zA-Z0-9])+([a-zA-Z0-9\._-])*@([a-zA-Z0-9_-])+([a-zA-Z0-9\._-]+)+$/', $bind)){
						$mailAddress = trim($bind);
					}
				}

				if(strlen($mailAddress)){
					$userDao = SOY2DAOFactory::create("user.SOYShop_UserDAO");
					try{
						$user = $userDao->getByMailAddress($mailAddress);
					}catch(Exception $e){
						$user = new SOYShop_User();
					}
					
					//パスワードが既に登録されている場合はパスワードの自動生成は行わない
					if(is_numeric($user->getId()) && !strlen(trim((string)$user->getPassword()))){
						include_once(SOY2::RootDir() . "base/func/common.php");
						SOY2::import("module.plugins.generate_password.util.GeneratePasswordUtil");
						$cnf = GeneratePasswordUtil::getConfig();
						$len = (isset($cnf["password_strlen"]) && is_numeric($cnf["password_strlen"])) ? (int)$cnf["password_strlen"] : 12;
						$pw = soyshop_create_random_string($len);
						GeneratePasswordUtil::saveAutoGeneratePassword($user->getMailAddress(), $pw);
						$user->setPassword($user->hashPassword($pw));
						try{
							$userDao->update($user);
						}catch(Exception $e){
							//
						}
					}
				}
			}

			SOYInquiryUtil::resetConfig($old);
		}
    }

	/**
	 * @param array, int
	 */
	private function _buildQueryAndBinds(array $columns, int $mode=self::MODE_MAIL){
		if(!is_array($columns) || !count($columns)) return array("", array());

		$values = array();
		foreach($columns as $column){
			$obj = $column->getColumn($this->form);

			switch($mode){
				case self::MODE_SHOP:
					$data = $obj->convertToSOYShop();
					break;
				default:
				case self::MODE_MAIL:
					$data = $obj->convertToSOYMail();
			}
			if($data) $values = array_merge($values, $data);
		}
		if(!count($values)) return array("", array());

		/*
		 * 投稿元フォーム情報を追加
		 */
		if(!isset($values[SOYMailConverter::SOYMAIL_ATTR3])) {
			$values[SOYMailConverter::SOYMAIL_ATTR3] = "投稿元フォーム：" . $this->form->getName();
		}

		/*
		 *  SQL文を生成する
		 */
		$keys = array();
		$alias = array();
		$binds = array();
		$cnt = 0;

		//メールアドレスの値があるか？チェック
		$isMailAddress = false;
		foreach($values as $key => $val) {
			if(strlen($key) < 1) continue;

			//文字列に@があるものの場合にメールアドレスとみなす
			if($key === "mail_address" && strpos($val, "@") > 0) $isMailAddress = true;

			$keys[$cnt] = $key;
			$alias[$cnt] = ":datum".$cnt;
			$binds[":datum".$cnt] = $val;

			$cnt++;
		}

		//keysが一つもない場合はここで処理を終了する
		if(!count($keys)) return array("", array());

		//メールアドレスの値がない場合はここで処理を終了する
		if(!$isMailAddress) return array("", array());

		//is_disabled
		$keys[] = "is_disabled";
		$alias[] = "0";

		if($mode == "shop" || $mode == self::MODE_SHOP){
			$keys[] = "user_type";
			$alias[] = 1;
		}

		//register_date, update_date
		$keys[] = "register_date";
		$keys[] = "update_date";
		$alias[] = ":now";
		$alias[] = ":now";
		$binds[":now"] = time();

		switch($mode){
			case self::MODE_MAIL:
				$tableName = "soymail_user";
				break;
			case self::MODE_SHOP:
			default:
				$tableName = "soyshop_user";
				break;

		}

		//SQLを組み立てる
		$sql  = "insert into ".$tableName."(" . implode(",", $keys) . ") ";
		$sql .= "values(". implode(",", $alias) . ")";
		return array($sql, $binds);
	}

    /**
     * 問い合わせ番号を生成
     *
     * [3桁以上FormId]-
     */
    function getTrackingNumber(SOYInquiry_Inquiry $inquiry){
    	for($i = 0;;$i++){
	    	$seed = $inquiry->getId().$inquiry->getCreateDate().$i;
	    	$dec = hexdec(substr(md5($seed), 0, 10));
	    	$hash = (string)(100000000000 + ($dec % 900000000000));
    		if($inquiry->getId() < 100000){
    			$trackingnum = substr($hash,2,4)."-".substr($hash,6,4);
    		}else{
    			$trackingnum = substr($hash,2,4)."-".substr($hash,6,4)."-".substr($hash,10,4);
    		}
   			$trackingnum = $inquiry->getFormId()."-".$trackingnum;
    		try{
	    		$inq = $this->getDAO()->getByTrackingNumber($trackingnum);
    		}catch(Exception $e){
				break;
    		}
    	}
	    return $trackingnum;

    }

	/**
	 * 問い合わせのフラグを一括更新
	 */
	function bulk_update_flag(array $ids, int $flag){
    	switch($flag){
    		case SOYInquiry_Inquiry::FLAG_NEW :
    		case SOYInquiry_Inquiry::FLAG_READ :
    		case SOYInquiry_Inquiry::FLAG_DELETED :
    			break;
    		default:
    			return false;
    	}

    	try{
	    	$dao = $this->getDAO();
	    	$dao->begin();
	    	foreach($ids as $id){
		    	if(!is_numeric($id)) continue;
				$dao->updateFlagById((int)$id, $flag, time());
	    	}
	    	$dao->commit();
	    	return true;
    	}catch(Exception $e){
			$dao->rollback();
    		return false;
    	}
	}

	/**
	 * 一括削除
	 */
	function bulk_delete(array $ids){
    	try{
	    	$dao = $this->getDAO();
	    	$dao->begin();
	    	foreach($ids as $id){
		    	if(!is_numeric($id)) continue;
		    	$dao->delete((int)$id);
	    	}
	    	$dao->commit();
	    	return true;
    	}catch(Exception $e){
			$dao->rollback();
    		return false;
    	}
	}

	// updateDateがないレコードでupdateDateを補完する
	function complementUpdateDate(){
		try{
			$inquiries = $this->getDAO()->getByUpdateDateAndFlag(0, SOYInquiry_Inquiry::FLAG_DELETED);
		}catch(Exception $e){
			$inquiries = array();
		}
		
		if(!count($inquiries)) return;

		foreach($inquiries as $inquiry){
			try{
				$this->getDAO()->update($inquiry);
			}catch(Exception $e){
				//
			}
		}
	}

	// 自動削除
	function executeAutoPhysicalDelete(){
		SOY2DAOFactory::importEntity("SOYInquiry_Inquiry");
		self::complementUpdateDate();

		$ids = $this->getDAO()->getSuggestionInquiryIdsForAutomaticPhysicalDeletion();
		if(count($ids)) self::bulk_delete($ids);
	}

    /**#@+
     *
     * @access public
     */
    function getForm() {
    	return $this->form;
    }
    function setForm($form) {
    	$this->form = $form;
    }
    /**#@-*/

	/** カートをIPアドレスで制限 **/
	function checkRecentInquiryCount(string $ipAddress){
		SOY2::import("domain.SOYInquiry_DataSetsDAO");

		//IPアドレス除外リスト
		$excludeListRaw = SOYInquiry_DataSets::get("execlude_ip_address_list", null);
		if(!isset($excludeListRaw)){
			$excludeList = array();
		}else{
			$excludeList = explode(",", $excludeListRaw);
		}

		//除外リストに127.0.0.1を加える localhostは無条件で除外
		$excludeList[] = "127.0.0.1";

		foreach($excludeList as $exclude){
			if($ipAddress == trim($exclude)) return false;
		}

		//指定のIPアドレスで1時間以内にお問い合わせが指定の件数あったか？
		$cnt = SOY2DAOFactory::create("SOYInquiry_BanIpAddressDAO")->countInquiryCountByIpAddressWithinHour($ipAddress, 1);
		return ($cnt >= SOYInquiry_DataSets::get("form_ban_count", 30));
	}

	function banIPAddress(string $ipAddress){
		$dao = SOY2DAOFactory::create("SOYInquiry_BanIpAddressDAO");
		$banObj = new SOYInquiry_BanIpAddress();
		$banObj->setIpAddress($ipAddress);
		try{
			$dao->insert($banObj);
		}catch(Exception $e){
			//
		}
	}

	function checkBanIpAddress(){
		return SOY2DAOFactory::create("SOYInquiry_BanIpAddressDAO")->checkBanByIpAddressAndUpdate($_SERVER['REMOTE_ADDR']);
	}

	/**
	 * @param string
	 * @return bool
	 */
	function isSpamMailAddress(string $mailAddress){
		// 基本的なメールアドレスのバリデーション
		if(!filter_var($mailAddress, FILTER_VALIDATE_EMAIL)) return true;

		if(is_numeric(strpos($mailAddress, "example"))){
			// testing@example.comはスパム扱い
			if(is_numeric(strpos($mailAddress, "testing"))) return true;
		}
	
		// ユーザー名とドメインに分解
		list($username, $domain) = explode('@', $mailAddress);
	
	    // --- パターン1: 子音の異常な連続（ランダム文字列の特徴） ---
	    // 英語で4つ以上、連続して子音（bcdfghjklmnpqrstvwxyz）が並んでいるか
		// ※ 提示された「OKPTWW」「jhzozttl」「bjhhzk」などはすべてこれに引っかかる
		$consonants_pattern = '/[bcdfghjklmnpqrstvwxyz]{4,}/i';
	    if(preg_match($consonants_pattern, $username) || preg_match($consonants_pattern, $domain)) return true; 
	
	    // --- パターン2: ドメインの階層が異常に深い、または細切れ ---
		// サブドメインが多すぎる（例: t.u.x.y.z.com のようにドットが5つ以上ある）
		if(substr_count($domain, '.') >= 5) return true;

		// --- パターン3: ドメインの各セクションが短すぎる or 長すぎるランダム ---
		// 例: jhzozttl.id.bjhhzk.com の「id」のような怪しい2文字など、
		// 極端に短いセクションと長いランダムセクションの組み合わせを警戒
		$domain_parts = explode('.', $domain);
	    foreach($domain_parts as $part) {
	        // 4文字以上で、かつ母音（aeiou）が1つも含まれないセクションがあればスパム扱い
	        if(strlen($part) >= 4 && !preg_match('/[aeiou]/i', $part)) return true;
	    }
	
	    return false;
	}
}
