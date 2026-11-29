(function (wp) {
  const el = wp.element.createElement;
  const fields = [
    ['sku', 'SKU', 'text'],
    ['barcode', 'Barcode', 'text'],
    ['cost_price', 'Giá nhập', 'number'],
    ['sale_price', 'Giá bán', 'number'],
    ['min_stock', 'Ngưỡng cảnh báo tồn kho', 'number']
  ];

  function ProductDetails() {
    const editor = wp.data.useSelect(select => ({
      type: select('core/editor').getCurrentPostType(),
      meta: select('core/editor').getEditedPostAttribute('meta') || {}
    }), []);
    const { editPost, toggleEditorPanelOpened } = wp.data.useDispatch('core/editor');
    wp.element.useEffect(() => {
      const panel = 'mkv-product-details/mkv-product-details';
      if (editor.type === 'mkv_product' && !wp.data.select('core/editor').isEditorPanelOpened(panel)) toggleEditorPanelOpened(panel);
    }, [editor.type]);
    if (editor.type !== 'mkv_product') return null;
    const update = (key, value) => editPost({ meta: { ...editor.meta, ['_mkv_' + key]: String(value) } });

    return el(wp.editor.PluginDocumentSettingPanel, {
      name: 'mkv-product-details', title: 'Thông tin sản phẩm'
    },
    ...fields.map(([key, label, type]) => el(wp.element.Fragment, { key },
    el(wp.components.TextControl, {
      id: 'mkv-editor-' + key,
      label,
      type,
      value: editor.meta['_mkv_' + key] ?? (key === 'min_stock' ? '0' : ''),
      min: type === 'number' ? (key === 'min_stock' ? 0 : 0.01) : undefined,
      step: type === 'number' ? (key === 'min_stock' ? 1 : 0.01) : undefined,
      maxLength: type === 'text' ? 190 : undefined,
      help: key === 'barcode' ? 'Để trống để tự sinh khi lưu.' : undefined,
      onChange: value => update(key, value)
    }),
    key === 'barcode' ? el(wp.components.Button, {
      variant: 'secondary',
      style: { marginBottom: '16px' },
      onClick: () => update('barcode', '893' + String(Math.floor(Math.random() * 1e9)).padStart(9, '0'))
    }, 'Sinh barcode') : null)),
    el('p', null, 'Tồn kho hiện tại: ' + mkvProductEditor.stock + '. Nhập/xuất/chuyển hàng tại Quản lý kho.'));
  }

  wp.plugins.registerPlugin('mkv-product-details', { render: ProductDetails });
})(window.wp);
