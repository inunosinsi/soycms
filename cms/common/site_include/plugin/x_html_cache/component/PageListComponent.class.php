<?php
SOY2::import("site_include.CMSPage");
SOY2::import("site_include.CMSBlogPage");
class PageListComponent extends HTMLList{

	private $pluginObj;

	function populateItem($entity){
		$id = (is_numeric($entity->getId())) ? (int)$entity->getId() : 0;

		$this->addCheckBox("page_item", array(
			"type"     => "checkbox",
			"name"     => "config_per_page[".$id."]",
			"value"    => 1,
			"selected" => (isset($this->pluginObj->config_per_page[$id])),
			"label"    => $entity->getTitle() . " (/{$entity->getUri()})",
			"class"    => ( ($entity->getPageType() == Page::PAGE_TYPE_BLOG ) ? "blog" : "" ),
			"elementId"=> "blog-{$id}",
			"onclick"  => "update_blog_pages('blog-{$id}');",
			"disabled" => (defined("PAGE_CHECKBOX_NO_ACTIVE") && PAGE_CHECKBOX_NO_ACTIVE)
		));

		$this->addModel("for_blog_page", array(
			"visible" => $entity->isBlog()
		));
		$this->addCheckBox("blog_top", array(
			"type"     => "checkbox",
			"name"     => "config_per_blog[".$id."][".CMSBlogPage::MODE_TOP."]",
			"value"    => 1,
			"selected" => (isset($this->pluginObj->config_per_blog[$id][CMSBlogPage::MODE_TOP])),
			"label"    => "トップページ",
			"elementId"=> "blog-{$id}-top",
			"disabled" => (defined("PAGE_CHECKBOX_NO_ACTIVE") && PAGE_CHECKBOX_NO_ACTIVE)
		));
		$this->addCheckBox("blog_month", array(
			"type"     => "checkbox",
			"name"     => "config_per_blog[".$id."][".CMSBlogPage::MODE_MONTH_ARCHIVE."]",
			"value"    => 1,
			"selected" => (isset($this->pluginObj->config_per_blog[$id][CMSBlogPage::MODE_MONTH_ARCHIVE])),
			"label"    => "月別アーカイブページ",
			"elementId"=> "blog-{$id}-month",
			"disabled" => (defined("PAGE_CHECKBOX_NO_ACTIVE") && PAGE_CHECKBOX_NO_ACTIVE)
		));
		$this->addCheckBox("blog_category", array(
			"type"     => "checkbox",
			"name"     => "config_per_blog[".$id."][".CMSBlogPage::MODE_CATEGORY_ARCHIVE."]",
			"value"    => 1,
			"selected" => (isset($this->pluginObj->config_per_blog[$id][CMSBlogPage::MODE_CATEGORY_ARCHIVE])),
			"label"    => "カテゴリーアーカイブページ",
			"elementId"=> "blog-{$id}-category",
			"disabled" => (defined("PAGE_CHECKBOX_NO_ACTIVE") && PAGE_CHECKBOX_NO_ACTIVE)
		));
		$this->addCheckBox("blog_entry",array(
			"type"     => "checkbox",
			"name"     => "config_per_blog[".$id."][".CMSBlogPage::MODE_ENTRY."]",
			"value"    => 1,
			"selected" => (isset($this->pluginObj->config_per_blog[$id][CMSBlogPage::MODE_ENTRY])),
			"label"    => "記事毎ページ",
			"elementId"=> "blog-{$id}-entry",
			"disabled" => (defined("PAGE_CHECKBOX_NO_ACTIVE") && PAGE_CHECKBOX_NO_ACTIVE)
		));

		if(!is_numeric($entity->getPageType())) return false;
		if($entity->getPageType() == Page::PAGE_TYPE_ERROR || $entity->getPageType() == Page::PAGE_TYPE_APPLICATION) return false;

		//sitemap.xmlを除く
		if(is_string($entity->getUri()) && soy2_strpos($entity->getUri(), "sitemap.xml") >= 0) return false;
	}


	function setPluginObj($pluginObj) {
		$this->pluginObj = $pluginObj;
	}
}
