/**
 * Gold Rates Frontend - Volatility Animation
 * Random walk price fluctuation system
 */
(function ($) {
  "use strict";

  const GoldRates = {
    container: null,
    config: {
      interval: 2000, // Default 2 seconds
      range: 2000, // Default ±2000 LKR
      enabled: true,
    },
    currentPrices: {},
    timer: null,

    init: function () {
      this.container = $("#sgr-cards");
      if (!this.container.length) return;

      // Load config from data attributes
      this.config.interval = parseInt(this.container.data("interval")) || 2000;
      this.config.range = parseInt(this.container.data("range")) || 2000;

      // Initialize base prices from data attributes
      this.initializePrices();

      // Start volatility animation
      this.start();
    },

    initializePrices: function () {
      const self = this;
      this.container.find(".sgr-card").each(function () {
        const $card = $(this);
        const karat = $card.data("karat");
        const baseBuy = parseFloat($card.data("base-buy"));
        const baseSell = parseFloat($card.data("base-sell"));

        if (!isNaN(baseBuy) && !isNaN(baseSell)) {
          self.currentPrices[karat] = {
            buying: baseBuy,
            selling: baseSell,
            baseBuy: baseBuy,  // Store base price for clamping
            baseSell: baseSell,
          };
        }
      });
    },

    formatNumber: function (num) {
      return Number(num).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
      });
    },

    updatePrice: function ($element, newValue) {
      $element.addClass("sgr-price-updating").text(this.formatNumber(newValue));

      setTimeout(function () {
        $element.removeClass("sgr-price-updating");
      }, 400);
    },

    tick: function () {
      const self = this;

      if (!this.config.enabled) return;

      this.container.find(".sgr-card").each(function () {
        const $card = $(this);
        const karat = $card.data("karat");

        if (!self.currentPrices[karat]) return;

        // Generate random offset within range (±range)
        const buyOffset =
          Math.random() * self.config.range * 2 - self.config.range;
        const sellOffset =
          Math.random() * self.config.range * 2 - self.config.range;

        // Calculate new prices from base + offset (stays within range)
        self.currentPrices[karat].buying = 
          self.currentPrices[karat].baseBuy + buyOffset;
        self.currentPrices[karat].selling = 
          self.currentPrices[karat].baseSell + sellOffset;

        // Update UI
        const $buy = $card.find(".sgr-buy-price");
        const $sell = $card.find(".sgr-sell-price");

        self.updatePrice($buy, self.currentPrices[karat].buying);
        self.updatePrice($sell, self.currentPrices[karat].selling);
      });
    },

    start: function () {
      const self = this;
      if (this.timer) clearInterval(this.timer);

      this.timer = setInterval(function () {
        self.tick();
      }, this.config.interval);
    },

    stop: function () {
      if (this.timer) {
        clearInterval(this.timer);
        this.timer = null;
      }
    },

    reset: function () {
      this.stop();
      this.initializePrices();

      const self = this;
      this.container.find(".sgr-card").each(function () {
        const $card = $(this);
        const karat = $card.data("karat");

        if (self.currentPrices[karat]) {
          $card
            .find(".sgr-buy-price")
            .text(self.formatNumber(self.currentPrices[karat].buying));
          $card
            .find(".sgr-sell-price")
            .text(self.formatNumber(self.currentPrices[karat].selling));
        }
      });

      this.start();
    },
  };

  // Initialize on document ready
  $(function () {
    GoldRates.init();
  });

  // Expose to window for external control
  window.GoldRates = GoldRates;
})(jQuery);
