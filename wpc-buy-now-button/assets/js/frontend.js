'use strict';

(function($) {
  $(document).on('click touch', '.wpcbn-btn', function(e) {
    if ($(this).hasClass('wpcbn-disabled') || $(this).hasClass('disabled') ||
        $(this).hasClass('wpc-disabled') || $(this).hasClass('woosb-disabled') ||
        $(this).hasClass('woosg-disabled') || $(this).hasClass('wooco-disabled') ||
        $(this).hasClass('woobt-disabled') || $(this).hasClass('woofs-disabled') ||
        $(this).hasClass('woopq-disabled') || $(this).hasClass('wpcpo-disabled')) {
      e.preventDefault();
    }
  });

  $(document).on('woovr_selected', function(e, selected) {
    let id = selected.attr('data-id');
    let pid = selected.attr('data-pid');
    let purchasable = selected.attr('data-purchasable');

    if (purchasable === 'yes' && id >= 0) {
      $('.wpcbn-btn[data-product_id="' + pid + '"]').
          removeClass('wpcbn-disabled');
    } else {
      $('.wpcbn-btn[data-product_id="' + pid + '"]').addClass('wpcbn-disabled');
    }

    $(document).trigger('wpcbn_woovr_selected', [selected]);
  });

  $(document).on('found_variation', function(e, t) {
    let pid = $(e['target']).
        closest('.variations_form').
        attr('data-product_id');

    if (t['is_in_stock'] && t['is_purchasable']) {
      $('.wpcbn-btn[data-product_id="' + pid + '"]').
          removeClass('wpcbn-disabled');
    } else {
      $('.wpcbn-btn[data-product_id="' + pid + '"]').addClass('wpcbn-disabled');
    }

    $(document).trigger('wpcbn_found_variation', [t]);
  });

  $(document).on('reset_data', function(e) {
    let pid = $(e['target']).
        closest('.variations_form').
        attr('data-product_id');

    // disable button
    $('.wpcbn-btn[data-product_id="' + pid + '"]').addClass('wpcbn-disabled');

    $(document).trigger('wpcbn_reset_data');
  });
})(jQuery);
