<?php
/*
** Copyright (C) 2001-2026 Zabbix SIA
**
** This program is free software: you can redistribute it and/or modify it under the terms of
** the GNU Affero General Public License as published by the Free Software Foundation, version 3.
**
** This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY;
** without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
** See the GNU Affero General Public License for more details.
**
** You should have received a copy of the GNU Affero General Public License along with this program.
** If not, see <https://www.gnu.org/licenses/>.
**/


/**
 * Zabbix UI 组件体系中的 HTML 标签基类。
 *
 * 所有面向 HTML 的 UI 组件（CDiv、CSpan、CForm、CTable 等）均继承自 CTag。
 * 提供完整的 HTML 属性管理、事件绑定、hint 提示框、menu popup 等功能。
 *
 * 核心特性：
 * - 支持成对标签（paired=true，如 <div></div>）和自闭合标签（paired=false，如 <input>）。
 * - 链式调用：几乎所有 setter 方法返回 $this，支持流畅的链式 API。
 * - 属性管理：setAttribute()/getAttribute()/removeAttribute() 统一管理 HTML 属性。
 * - 自动转义：addItem() 传入字符串自动 htmlspecialchars 转义，防止 XSS。
 * - 事件绑定：onClick()/onChange()/onMouseover() 等快捷方法。
 * - 提示框：setHint() 添加鼠标悬浮提示；setAjaxHint() 添加异步加载提示。
 * - 菜单弹出：setMenuPopup() 绑定右键或点击弹出菜单数据。
 *
 * 使用示例：
 *   (new CTag('div', true, 'Hello'))
 *       ->addClass('my-class')
 *       ->setId('my-id')
 *       ->setHint('Tooltip text')
 *       ->onClick('alert(1)')
 *       ->toString();
 */
class CTag extends CObject {

	/**
	 * The list of tag attributes.
	 *
	 * @var array
	 */
	protected $attributes = [];

	/**
	 * The name of the tag.
	 *
	 * @var string
	 */
	protected $tagname = '';

	/**
	 * The type of tag.
	 *
	 * @var bool
	 */
	private $paired = false;

	/**
	 * 构造函数。
	 *
	 * @param string $tagname  HTML 标签名（如 'div', 'span', 'input'）。
	 * @param bool   $paired   是否为成对标签。true = 成对（如 <div></div>），false = 自闭合（如 <input>）。
	 * @param mixed  $body     可选的标签内容，会通过 addItem() 添加。
	 */
	public function __construct(string $tagname, bool $paired = false, $body = null) {
		parent::__construct();

		$this->tagname = $tagname;
		$this->paired = $paired;

		if (!is_null($body)) {
			$this->addItem($body);
		}
	}

	/**
	 * 渲染起始标签，如 <div class="foo">。
	 * 自动将属性值做 htmlspecialchars 转义。
	 *
	 * @return string
	 */
	protected function startToString() {
		$attributes = '';

		foreach ($this->attributes as $key => $value) {
			if ($value !== null) {
				$attributes .= ' '.$key.'="'.htmlspecialchars($value, ENT_QUOTES, 'UTF-8').'"';
			}
		}

		return '<'.$this->tagname.$attributes.'>';
	}

	/**
	 * 渲染标签 body 内容（子元素）。不对自身执行 destroy。
	 *
	 * @return string
	 */
	protected function bodyToString() {
		return parent::toString(false);
	}

	/**
	 * 渲染结束标签。成对标签返回 </tagname>，自闭合标签返回空字符串。
	 *
	 * @return string
	 */
	protected function endToString() {
		$res = ($this->paired) ? '</'.$this->tagname.'>' : '';

		return $res;
	}

	/**
	 * 完整渲染 HTML 标签。依次拼接 起始标签 + body + 结束标签。
	 *
	 * @param bool $destroy  渲染后是否销毁自身。
	 * @return string
	 */
	public function toString($destroy = true) {
		$res = $this->startToString();
		$res .= $this->bodyToString();
		$res .= $this->endToString();

		if ($destroy) {
			$this->destroy();
		}

		return $res;
	}

	/**
	 * 添加子元素。与 CObject::addItem 的区别是：传入字符串会自动 htmlspecialchars 转义，
	 * 防止 XSS 攻击。如果传入的是对象（如其他 CTag），则不转义。
	 *
	 * @param mixed $value
	 * @return $this
	 */
	public function addItem($value) {
		if (is_string($value)) {
			$value = htmlspecialchars($value, ENT_NOQUOTES, 'UTF-8');
		}

		parent::addItem($value);
		return $this;
	}

	public function setName($value) {
		$this->setAttribute('name', $value);
		return $this;
	}

	public function getName() {
		return $this->getAttribute('name');
	}

	/**
	 * 追加 CSS class。不会覆盖已有的 class，而是在后面追加。
	 *
	 * @param string $class  要追加的 CSS 类名。
	 * @return $this
	 */
	public function addClass($class) {
		if ($class !== null) {
			if (!array_key_exists('class', $this->attributes) || $this->attributes['class'] === '') {
				$this->attributes['class'] = $class;
			}
			else {
				$this->attributes['class'] .= ' '.$class;
			}
		}

		return $this;
	}

	public function getAttribute($name) {
		return isset($this->attributes[$name]) ? $this->attributes[$name] : null;
	}

	/**
	 * 设置 HTML 属性。支持字符串、对象和数组值（对象/数组会自动转换为 JSON）。
	 *
	 * @param string       $name   属性名。
	 * @param mixed        $value  属性值。
	 * @return $this
	 */
	public function setAttribute($name, $value) {
		if (is_object($value)) {
			$value = unpack_object($value);
		}
		elseif (is_array($value)) {
			$value = json_encode($value);
		}
		$this->attributes[$name] = $value;
		return $this;
	}

	public function removeAttribute($name) {
		unset($this->attributes[$name]);
		return $this;
	}

	/**
	 * 添加 DOM 事件属性（如 onclick、onchange），内部辅助方法。
	 */
	private function addAction($name, $value) {
		$this->attributes[$name] = $value;
		return $this;
	}

	/**
	 * 为元素添加鼠标悬浮提示框（hint box）。
	 *
	 * 通过 data-hintbox 系列属性配置，由前端 JavaScript 渲染。
	 *
	 * @param string|array|CTag $text            提示框内容。
	 * @param string            $span_class      外层 span 的 CSS 类名。
	 * @param bool              $freeze_on_click 是否允许鼠标点击"冻结"提示框（使其不消失）。默认 true。
	 * @param string            $styles          自定义 CSS 样式（如 "color: red; font-size: 12px;"）。
	 * @param int               $delay           显示前的延迟时间（毫秒）。
	 * @return CTag
	 */
	public function setHint($text, $span_class = '', $freeze_on_click = true, $styles = '', $delay = null) {
		$this->setAttribute('data-hintbox-contents', (new CTag('', false, $text))->bodyToString());

		$this->setAttribute('data-hintbox', '1');

		if ($span_class !== '') {
			$this->setAttribute('data-hintbox-class', $span_class);
		}

		if ($styles !== '') {
			$this->setAttribute('data-hintbox-style', $styles);
		}

		if ($freeze_on_click) {
			$this->setAttribute('data-hintbox-static', '1');
		}

		if ($delay !== null) {
			$this->setAttribute('data-hintbox-delay', $delay);
		}

		return $this;
	}

	/**
	 * Add a hint box with preloader to the element.
	 *
	 * @param array  $data
	 * @param string $span_class
	 * @param bool   $freeze_on_click
	 * @param string $styles
	 *
	 * @return $this
	 */
	public function setAjaxHint(array $data, string $span_class = '', bool $freeze_on_click = true,
			string $styles = ''): CTag {
		$this
			->setAttribute('data-hintbox-preload', $data)
			->setHint('', $span_class, $freeze_on_click, $styles);

		return $this;
	}

	/**
	 * Set data for menu popup.
	 *
	 * @param array $data
	 */
	public function setMenuPopup(array $data) {
		$this->setAttribute('data-menu-popup', $data);
		$this->setAttribute('aria-expanded', 'false');

		if (!$this->getAttribute('disabled')) {
			$this->setAttribute('aria-haspopup', 'true');
		}

		return $this;
	}

	/**
	 * 绑定 change 事件。值改变时触发。
	 */
	public function onChange($script) {
		$this->addAction('onchange', $script);
		return $this;
	}

	/**
	 * 绑定 click 事件。鼠标点击时触发。
	 */
	public function onClick($script) {
		$this->addAction('onclick', $script);
		return $this;
	}

	/**
	 * 绑定 mouseover 事件。鼠标移入时触发。
	 */
	public function onMouseover($script) {
		$this->addAction('onmouseover', $script);
		return $this;
	}

	/**
	 * 绑定 mouseout 事件。鼠标移出时触发。
	 */
	public function onMouseout($script) {
		$this->addAction('onmouseout', $script);
		return $this;
	}

	/**
	 * 绑定 keyup 事件。按键弹起时触发。
	 */
	public function onKeyup($script) {
		$this->addAction('onkeyup', $script);
		return $this;
	}

	/**
	 * 追加内联 CSS 样式。追加到已有的 style 属性末尾。传入 null 则删除 style 属性。
	 *
	 * @param string|null $value  CSS 样式字符串，如 "width: 100px;"。
	 * @return $this
	 */
	public function addStyle($value) {
		if (!isset($this->attributes['style'])) {
			$this->attributes['style'] = '';
		}
		if (isset($value)) {
			$this->attributes['style'] .= $value;
		}
		else {
			unset($this->attributes['style']);
		}
		return $this;
	}

	public function error($value) {
		error('class('.get_class($this).') - '.$value);
		return 1;
	}

	public function setTitle($value) {
		$this->setAttribute('title', $value);
		return $this;
	}

	public function setId($id) {
		$this->setAttribute('id', $id);
		return $this;
	}

	public function getId() {
		return $this->getAttribute('id');
	}

	/**
	 * Remove ID attribute from tag.
	 *
	 * @return CTag
	 */
	public function removeId() {
		$this->removeAttribute('id');

		return $this;
	}

	/**
	 * Set or reset element 'aria-required' attribute.
	 *
	 * @param bool $is_required  Define aria-required attribute for element.
	 *
	 * @return $this
	 */
	public function setAriaRequired($is_required = true) {
		if ($is_required) {
			$this->setAttribute('aria-required', 'true');
		}
		else {
			$this->removeAttribute('aria-required');
		}

		return $this;
	}
}
