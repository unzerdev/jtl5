(function(){function r(e,n,t){function o(i,f){if(!n[i]){if(!e[i]){var c="function"==typeof require&&require;if(!f&&c)return c(i,!0);if(u)return u(i,!0);var a=new Error("Cannot find module '"+i+"'");throw a.code="MODULE_NOT_FOUND",a}var p=n[i]={exports:{}};e[i][0].call(p.exports,function(r){var n=e[i][1][r];return o(n||r)},p,p.exports,r,e,n,t)}return n[i].exports}for(var u="function"==typeof require&&require,i=0;i<t.length;i++)o(t[i]);return o}return r})()({1:[function(require,module,exports){
"use strict";

var _interopRequireDefault = require("@babel/runtime/helpers/interopRequireDefault");

Object.defineProperty(exports, "__esModule", {
  value: true
});
exports["default"] = void 0;

var _regenerator = _interopRequireDefault(require("@babel/runtime/regenerator"));

var _toConsumableArray2 = _interopRequireDefault(require("@babel/runtime/helpers/toConsumableArray"));

var _asyncToGenerator2 = _interopRequireDefault(require("@babel/runtime/helpers/asyncToGenerator"));

var _classCallCheck2 = _interopRequireDefault(require("@babel/runtime/helpers/classCallCheck"));

var _createClass2 = _interopRequireDefault(require("@babel/runtime/helpers/createClass"));

var _defineProperty2 = _interopRequireDefault(require("@babel/runtime/helpers/defineProperty"));

var _errors = _interopRequireDefault(require("../utils/errors"));

/** @typedef {import('./types').ExpressButtonsOptions} ExpressButtonsOptions */

/** @typedef {import('./types').UnzerPaymentElement} UnzerPaymentElement */

/** @typedef {import('./types').UnzerSubmitResult} UnzerSubmitResult */
var ExpressButtons = /*#__PURE__*/function () {
  /** @type {HTMLElement} */

  /** @type {ErrorHandler} */

  /** @type {ExpressButtonsOptions} */

  /** @type {Boolean} PayPal express payment is currently being started (prevents multiple payments on double click) */

  /**
   * @param {HTMLElement} el Container element holding the express buttons
   * @param {ExpressButtonsOptions} options
   */
  function ExpressButtons(el, options) {
    (0, _classCallCheck2["default"])(this, ExpressButtons);
    (0, _defineProperty2["default"])(this, "el", void 0);
    (0, _defineProperty2["default"])(this, "errorHandler", void 0);
    (0, _defineProperty2["default"])(this, "options", void 0);
    (0, _defineProperty2["default"])(this, "paypalPending", false);
    this.el = el;
    this.el.dataset.unzerExpressButtonsInit = "1"; // Only use the error container of these buttons (there may be multiple express button containers on the page)

    this.errorHandler = new _errors["default"]($(this.el).find('.error-container'), null);
    this.options = options;
    this.includeJs();
    this.boot();
  }
  /**
   * Load the Unzer UI components script once per page
   */


  (0, _createClass2["default"])(ExpressButtons, [{
    key: "includeJs",
    value: function includeJs() {
      if (!document.querySelector('script[src*="static-v2.unzer.com/v2/ui-components/index.js"]')) {
        var script = document.createElement('script');
        script.type = 'module';
        script.src = 'https://static-v2.unzer.com/v2/ui-components/index.js';
        document.head.appendChild(script);
      }
    }
    /**
     * Register the express buttons once the <unzer-payment> component is defined
     */

  }, {
    key: "boot",
    value: function boot() {
      var _this = this;

      customElements.whenDefined('unzer-payment').then(function () {
        /** @type {UnzerPaymentElement|null} */
        var unzerExpressPayment = _this.el.querySelector('.unzer-express-payment');
        /** @type {HTMLElement|null} */


        var unzerPaypalExpress = _this.el.querySelector('.unzer-paypal-express');
        /** @type {HTMLElement|null} */


        var unzerGooglePay = _this.el.querySelector('.unzer-google-pay');
        /** @type {HTMLElement|null} */


        var unzerApplePay = _this.el.querySelector('.unzer-apple-pay');

        if (!unzerExpressPayment) {
          return;
        }

        if (_this.options.keyPairConfig) {
          unzerExpressPayment.setMerchantConfigData(_this.options.keyPairConfig);
        }

        if (unzerPaypalExpress) {
          _this.registerPaypalExpress(unzerPaypalExpress, unzerExpressPayment);
        }

        if (unzerGooglePay) {
          _this.registerGooglePay(unzerGooglePay, unzerExpressPayment);

          var container = unzerGooglePay.parentNode;
          unzerGooglePay.remove();
          container.appendChild(unzerGooglePay);
        }

        if (unzerApplePay) {
          _this.registerApplePay(unzerApplePay, unzerExpressPayment);

          var _container = unzerApplePay.parentNode;
          unzerApplePay.remove();

          _container.appendChild(unzerApplePay);
        }
      })["catch"](function () {
        _this.showError();
      });
    }
    /**
     * @param {HTMLElement} unzerGooglePay The <unzer-google-pay> element
     * @param {UnzerPaymentElement} unzerExpressPayment
     */

  }, {
    key: "registerGooglePay",
    value: function registerGooglePay(unzerGooglePay, unzerExpressPayment) {
      var _this2 = this;

      unzerExpressPayment.setGooglePayData({
        gatewayMerchantId: this.options.googlePay.gatewayMerchantId,
        merchantInfo: this.options.googlePay.merchantInfo,
        transactionInfo: {
          currencyCode: this.options.googlePay.transactionInfo.currencyCode,
          countryCode: this.options.googlePay.transactionInfo.countryCode,
          totalPriceStatus: 'ESTIMATED',
          checkoutOption: 'DEFAULT',
          totalPrice: this.options.googlePay.transactionInfo.totalPrice
        },
        buttonOptions: {
          buttonColor: this.options.googlePay.buttonOptions.buttonColor,
          buttonSizeMode: this.options.googlePay.buttonOptions.buttonSize
        },
        allowedCardNetworks: this.options.googlePay.allowedCardNetworks,
        allowCreditCards: this.options.googlePay.allowCreditCards,
        allowPrepaidCards: this.options.googlePay.allowPrepaidCards,
        billingAddressParameters: {
          format: 'FULL'
        },
        billingAddressRequired: true,
        emailRequired: true,
        shippingAddressRequired: true,
        shippingOptionRequired: false,
        shippingOptionParameters: {},
        onPaymentDataChangedCallback: function onPaymentDataChangedCallback() {
          return {};
        },

        /**
         * @param {Object} paymentData Google Pay PaymentData
         * @param {Function} approve
         * @param {Function} reject
         * @returns {Promise<void>}
         */
        onPaymentAuthorizedCallback: function () {
          var _onPaymentAuthorizedCallback = (0, _asyncToGenerator2["default"])( /*#__PURE__*/_regenerator["default"].mark(function _callee(paymentData, approve, reject) {
            return _regenerator["default"].wrap(function _callee$(_context) {
              while (1) {
                switch (_context.prev = _context.next) {
                  case 0:
                    _context.next = 2;
                    return _this2.onPaymentAuthorizedCallback('s360_unzer_shop5:express:googlepay', unzerExpressPayment, [paymentData], approve, reject);

                  case 2:
                  case "end":
                    return _context.stop();
                }
              }
            }, _callee);
          }));

          function onPaymentAuthorizedCallback(_x, _x2, _x3) {
            return _onPaymentAuthorizedCallback.apply(this, arguments);
          }

          return onPaymentAuthorizedCallback;
        }()
      });
    }
    /**
     * @param {HTMLElement} unzerApplePay The <unzer-apple-pay> element
     * @param {UnzerPaymentElement} unzerExpressPayment
     */

  }, {
    key: "registerApplePay",
    value: function registerApplePay(unzerApplePay, unzerExpressPayment) {
      var _this3 = this;

      /** @type {Object} */
      var applePayPaymentRequest = {
        countryCode: this.options.applePay.countryCode,
        currencyCode: this.options.applePay.currencyCode,
        supportedNetworks: this.options.applePay.supportedNetworks,
        merchantCapabilities: this.options.applePay.merchantCapabilities,
        total: this.options.applePay.total,
        requiredShippingContactFields: ['postalAddress', 'name', 'email', 'phone'],
        requiredBillingContactFields: ['postalAddress', 'name', 'email', 'phone'],

        /**
         * @param {Object} paymentData Apple Pay payment
         * @param {Function} approve
         * @param {Function} reject
         * @param {{payment: {shippingContact: Object, billingContact: Object}}} event
         * @returns {Promise<void>}
         */
        onPaymentAuthorizedCallback: function () {
          var _onPaymentAuthorizedCallback2 = (0, _asyncToGenerator2["default"])( /*#__PURE__*/_regenerator["default"].mark(function _callee2(paymentData, approve, reject, event) {
            var shippingContact, billingContact;
            return _regenerator["default"].wrap(function _callee2$(_context2) {
              while (1) {
                switch (_context2.prev = _context2.next) {
                  case 0:
                    shippingContact = event.payment.shippingContact; // Store the shipping contact data for express checkout

                    billingContact = event.payment.billingContact; // Store the billing contact data for express checkout

                    _context2.next = 4;
                    return _this3.onPaymentAuthorizedCallback('s360_unzer_shop5:express:applepay', unzerExpressPayment, [paymentData, shippingContact, billingContact], approve, reject);

                  case 4:
                  case "end":
                    return _context2.stop();
                }
              }
            }, _callee2);
          }));

          function onPaymentAuthorizedCallback(_x4, _x5, _x6, _x7) {
            return _onPaymentAuthorizedCallback2.apply(this, arguments);
          }

          return onPaymentAuthorizedCallback;
        }()
      }; // applePayPaymentRequest.initApplePaySession = (applePaySession) => {
      //     const session = applePaySession;
      // };

      unzerExpressPayment === null || unzerExpressPayment === void 0 ? void 0 : unzerExpressPayment.setApplePayData(applePayPaymentRequest);
    }
    /**
     * @param {HTMLElement} paypalButton The <unzer-paypal-express> element
     * @param {UnzerPaymentElement} unzerExpressPayment
     */

  }, {
    key: "registerPaypalExpress",
    value: function registerPaypalExpress(paypalButton, unzerExpressPayment) {
      var _this4 = this;

      paypalButton.id = 'unzer-paypal-button-' + Math.floor(Math.random() * 10000);
      paypalButton.addEventListener("click", /*#__PURE__*/function () {
        var _ref = (0, _asyncToGenerator2["default"])( /*#__PURE__*/_regenerator["default"].mark(function _callee3(
        /** @type {MouseEvent} */
        event) {
          var redirecting;
          return _regenerator["default"].wrap(function _callee3$(_context3) {
            while (1) {
              switch (_context3.prev = _context3.next) {
                case 0:
                  event.stopPropagation();

                  if (!_this4.paypalPending) {
                    _context3.next = 3;
                    break;
                  }

                  return _context3.abrupt("return");

                case 3:
                  _this4.paypalPending = true;
                  _context3.next = 6;
                  return _this4.onPaymentAuthorizedCallback('s360_unzer_shop5:express:paypal', unzerExpressPayment);

                case 6:
                  redirecting = _context3.sent;

                  // Allow a new attempt if the payment could not be started (on success we are redirected to PayPal)
                  if (!redirecting) {
                    _this4.paypalPending = false;
                  }

                case 8:
                case "end":
                  return _context3.stop();
              }
            }
          }, _callee3);
        }));

        return function (_x8) {
          return _ref.apply(this, arguments);
        };
      }());
    }
    /**
     *
     * @param {String} endpoint
     * @param {UnzerPaymentElement} unzerExpressPayment
     * @param {Array} payload
     * @param {Function} approve
     * @param {Function} reject
     * @returns {Promise<Boolean>} true if the customer is redirected to the next step
     */

  }, {
    key: "onPaymentAuthorizedCallback",
    value: function () {
      var _onPaymentAuthorizedCallback3 = (0, _asyncToGenerator2["default"])( /*#__PURE__*/_regenerator["default"].mark(function _callee4(endpoint, unzerExpressPayment) {
        var _response, _response$submitRespo, _data, _data2;

        var payload,
            approve,
            reject,
            response,
            data,
            _args4 = arguments;
        return _regenerator["default"].wrap(function _callee4$(_context4) {
          while (1) {
            switch (_context4.prev = _context4.next) {
              case 0:
                payload = _args4.length > 2 && _args4[2] !== undefined ? _args4[2] : [];
                approve = _args4.length > 3 && _args4[3] !== undefined ? _args4[3] : function () {};
                reject = _args4.length > 4 && _args4[4] !== undefined ? _args4[4] : function () {};
                _context4.prev = 3;
                _context4.next = 6;
                return unzerExpressPayment.submit();

              case 6:
                response = _context4.sent;
                _context4.next = 15;
                break;

              case 9:
                _context4.prev = 9;
                _context4.t0 = _context4["catch"](3);
                reject();
                console.warn(_context4.t0);
                this.showError();
                return _context4.abrupt("return", false);

              case 15:
                if ((_response = response) !== null && _response !== void 0 && (_response$submitRespo = _response.submitResponse) !== null && _response$submitRespo !== void 0 && _response$submitRespo.success) {
                  _context4.next = 19;
                  break;
                }

                reject();
                this.showError();
                return _context4.abrupt("return", false);

              case 19:
                _context4.prev = 19;
                _context4.next = 22;
                return this.ioRequest(endpoint, [response.submitResponse.data.id].concat((0, _toConsumableArray2["default"])(payload)));

              case 22:
                data = _context4.sent;
                _context4.next = 31;
                break;

              case 25:
                _context4.prev = 25;
                _context4.t1 = _context4["catch"](19);
                reject();
                console.warn(_context4.t1);
                this.showError();
                return _context4.abrupt("return", false);

              case 31:
                if (!(((_data = data) === null || _data === void 0 ? void 0 : _data.success) === false)) {
                  _context4.next = 38;
                  break;
                }

                reject(); // The server saved an error alert in the session and may redirect e.g. to the registration form

                if (!data.redirectUrl) {
                  _context4.next = 36;
                  break;
                }

                location.href = data.redirectUrl;
                return _context4.abrupt("return", true);

              case 36:
                this.showError();
                return _context4.abrupt("return", false);

              case 38:
                if ((_data2 = data) !== null && _data2 !== void 0 && _data2.redirectUrl) {
                  _context4.next = 42;
                  break;
                }

                reject();
                this.showError();
                return _context4.abrupt("return", false);

              case 42:
                approve();
                location.href = data.redirectUrl;
                return _context4.abrupt("return", true);

              case 45:
              case "end":
                return _context4.stop();
            }
          }
        }, _callee4, this, [[3, 9], [19, 25]]);
      }));

      function onPaymentAuthorizedCallback(_x9, _x10) {
        return _onPaymentAuthorizedCallback3.apply(this, arguments);
      }

      return onPaymentAuthorizedCallback;
    }()
    /**
     * Promise wrapper for a JTL IO request
     *
     * @param {String} name IO endpoint
     * @param {Array} params
     * @returns {Promise<Object>}
     */

  }, {
    key: "ioRequest",
    value: function ioRequest(name, params) {
      return new Promise(function (resolve, reject) {
        $.evo.io().request({
          name: name,
          params: params
        }, {},
        /**
         * @param {*} error
         * @param {Object} data
         */
        function (error, data) {
          return error ? reject(error) : resolve(data);
        });
      });
    }
  }, {
    key: "showError",
    value: function showError() {
      this.errorHandler.$wrapper.show();
    }
  }]);
  return ExpressButtons;
}();

exports["default"] = ExpressButtons;

},{"../utils/errors":3,"@babel/runtime/helpers/asyncToGenerator":6,"@babel/runtime/helpers/classCallCheck":7,"@babel/runtime/helpers/createClass":8,"@babel/runtime/helpers/defineProperty":9,"@babel/runtime/helpers/interopRequireDefault":10,"@babel/runtime/helpers/toConsumableArray":14,"@babel/runtime/regenerator":17}],2:[function(require,module,exports){
"use strict";

var _interopRequireDefault = require("@babel/runtime/helpers/interopRequireDefault");

var _expressButtons = _interopRequireDefault(require("./express-buttons"));

document.addEventListener('DOMContentLoaded', function () {
  var expressButtons = document.querySelectorAll('[data-unzer-payment-express-buttons]');

  if (!expressButtons || expressButtons.length === 0) {
    return;
  }

  expressButtons.forEach(function (el) {
    if (!el.dataset.unzerExpressButtonsInit) {
      try {
        new _expressButtons["default"](el, JSON.parse(el.dataset.unzerPaymentExpressButtonsOptions) || {});
      } catch (err) {
        console.error(err);
      }
    }
  });
});

},{"./express-buttons":1,"@babel/runtime/helpers/interopRequireDefault":10}],3:[function(require,module,exports){
"use strict";

var _interopRequireDefault = require("@babel/runtime/helpers/interopRequireDefault");

Object.defineProperty(exports, "__esModule", {
  value: true
});
exports["default"] = void 0;

var _classCallCheck2 = _interopRequireDefault(require("@babel/runtime/helpers/classCallCheck"));

var _createClass2 = _interopRequireDefault(require("@babel/runtime/helpers/createClass"));

var ErrorHandler = /*#__PURE__*/function () {
  /**
   * @param {JQuery<HTMLElement>|null} $wrapper Wrapper for Container to display error messages in
   * @param {JQuery<HTMLElement>|null} $holder Container to display error messages in
   */
  function ErrorHandler($wrapper, $holder) {
    (0, _classCallCheck2["default"])(this, ErrorHandler);
    this.$wrapper = $wrapper || $('#error-container');
    this.$holder = $holder || this.$wrapper.find('.alert');
  }
  /**
   * Show Error message
   * @param {String} message
   */


  (0, _createClass2["default"])(ErrorHandler, [{
    key: "show",
    value: function show(message) {
      this.$wrapper.show();
      this.$holder.html(message);
    }
    /**
     * Hide error message
     */

  }, {
    key: "hide",
    value: function hide() {
      this.$wrapper.hide();
      this.$holder.html();
    }
  }]);
  return ErrorHandler;
}();

exports["default"] = ErrorHandler;

},{"@babel/runtime/helpers/classCallCheck":7,"@babel/runtime/helpers/createClass":8,"@babel/runtime/helpers/interopRequireDefault":10}],4:[function(require,module,exports){
function _arrayLikeToArray(arr, len) {
  if (len == null || len > arr.length) len = arr.length;

  for (var i = 0, arr2 = new Array(len); i < len; i++) {
    arr2[i] = arr[i];
  }

  return arr2;
}

module.exports = _arrayLikeToArray, module.exports.__esModule = true, module.exports["default"] = module.exports;
},{}],5:[function(require,module,exports){
var arrayLikeToArray = require("./arrayLikeToArray.js");

function _arrayWithoutHoles(arr) {
  if (Array.isArray(arr)) return arrayLikeToArray(arr);
}

module.exports = _arrayWithoutHoles, module.exports.__esModule = true, module.exports["default"] = module.exports;
},{"./arrayLikeToArray.js":4}],6:[function(require,module,exports){
function asyncGeneratorStep(gen, resolve, reject, _next, _throw, key, arg) {
  try {
    var info = gen[key](arg);
    var value = info.value;
  } catch (error) {
    reject(error);
    return;
  }

  if (info.done) {
    resolve(value);
  } else {
    Promise.resolve(value).then(_next, _throw);
  }
}

function _asyncToGenerator(fn) {
  return function () {
    var self = this,
        args = arguments;
    return new Promise(function (resolve, reject) {
      var gen = fn.apply(self, args);

      function _next(value) {
        asyncGeneratorStep(gen, resolve, reject, _next, _throw, "next", value);
      }

      function _throw(err) {
        asyncGeneratorStep(gen, resolve, reject, _next, _throw, "throw", err);
      }

      _next(undefined);
    });
  };
}

module.exports = _asyncToGenerator, module.exports.__esModule = true, module.exports["default"] = module.exports;
},{}],7:[function(require,module,exports){
function _classCallCheck(instance, Constructor) {
  if (!(instance instanceof Constructor)) {
    throw new TypeError("Cannot call a class as a function");
  }
}

module.exports = _classCallCheck, module.exports.__esModule = true, module.exports["default"] = module.exports;
},{}],8:[function(require,module,exports){
function _defineProperties(target, props) {
  for (var i = 0; i < props.length; i++) {
    var descriptor = props[i];
    descriptor.enumerable = descriptor.enumerable || false;
    descriptor.configurable = true;
    if ("value" in descriptor) descriptor.writable = true;
    Object.defineProperty(target, descriptor.key, descriptor);
  }
}

function _createClass(Constructor, protoProps, staticProps) {
  if (protoProps) _defineProperties(Constructor.prototype, protoProps);
  if (staticProps) _defineProperties(Constructor, staticProps);
  Object.defineProperty(Constructor, "prototype", {
    writable: false
  });
  return Constructor;
}

module.exports = _createClass, module.exports.__esModule = true, module.exports["default"] = module.exports;
},{}],9:[function(require,module,exports){
function _defineProperty(obj, key, value) {
  if (key in obj) {
    Object.defineProperty(obj, key, {
      value: value,
      enumerable: true,
      configurable: true,
      writable: true
    });
  } else {
    obj[key] = value;
  }

  return obj;
}

module.exports = _defineProperty, module.exports.__esModule = true, module.exports["default"] = module.exports;
},{}],10:[function(require,module,exports){
function _interopRequireDefault(obj) {
  return obj && obj.__esModule ? obj : {
    "default": obj
  };
}

module.exports = _interopRequireDefault, module.exports.__esModule = true, module.exports["default"] = module.exports;
},{}],11:[function(require,module,exports){
function _iterableToArray(iter) {
  if (typeof Symbol !== "undefined" && iter[Symbol.iterator] != null || iter["@@iterator"] != null) return Array.from(iter);
}

module.exports = _iterableToArray, module.exports.__esModule = true, module.exports["default"] = module.exports;
},{}],12:[function(require,module,exports){
function _nonIterableSpread() {
  throw new TypeError("Invalid attempt to spread non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method.");
}

module.exports = _nonIterableSpread, module.exports.__esModule = true, module.exports["default"] = module.exports;
},{}],13:[function(require,module,exports){
var _typeof = require("./typeof.js")["default"];

function _regeneratorRuntime() {
  "use strict";
  /*! regenerator-runtime -- Copyright (c) 2014-present, Facebook, Inc. -- license (MIT): https://github.com/facebook/regenerator/blob/main/LICENSE */

  module.exports = _regeneratorRuntime = function _regeneratorRuntime() {
    return exports;
  }, module.exports.__esModule = true, module.exports["default"] = module.exports;
  var exports = {},
      Op = Object.prototype,
      hasOwn = Op.hasOwnProperty,
      $Symbol = "function" == typeof Symbol ? Symbol : {},
      iteratorSymbol = $Symbol.iterator || "@@iterator",
      asyncIteratorSymbol = $Symbol.asyncIterator || "@@asyncIterator",
      toStringTagSymbol = $Symbol.toStringTag || "@@toStringTag";

  function define(obj, key, value) {
    return Object.defineProperty(obj, key, {
      value: value,
      enumerable: !0,
      configurable: !0,
      writable: !0
    }), obj[key];
  }

  try {
    define({}, "");
  } catch (err) {
    define = function define(obj, key, value) {
      return obj[key] = value;
    };
  }

  function wrap(innerFn, outerFn, self, tryLocsList) {
    var protoGenerator = outerFn && outerFn.prototype instanceof Generator ? outerFn : Generator,
        generator = Object.create(protoGenerator.prototype),
        context = new Context(tryLocsList || []);
    return generator._invoke = function (innerFn, self, context) {
      var state = "suspendedStart";
      return function (method, arg) {
        if ("executing" === state) throw new Error("Generator is already running");

        if ("completed" === state) {
          if ("throw" === method) throw arg;
          return doneResult();
        }

        for (context.method = method, context.arg = arg;;) {
          var delegate = context.delegate;

          if (delegate) {
            var delegateResult = maybeInvokeDelegate(delegate, context);

            if (delegateResult) {
              if (delegateResult === ContinueSentinel) continue;
              return delegateResult;
            }
          }

          if ("next" === context.method) context.sent = context._sent = context.arg;else if ("throw" === context.method) {
            if ("suspendedStart" === state) throw state = "completed", context.arg;
            context.dispatchException(context.arg);
          } else "return" === context.method && context.abrupt("return", context.arg);
          state = "executing";
          var record = tryCatch(innerFn, self, context);

          if ("normal" === record.type) {
            if (state = context.done ? "completed" : "suspendedYield", record.arg === ContinueSentinel) continue;
            return {
              value: record.arg,
              done: context.done
            };
          }

          "throw" === record.type && (state = "completed", context.method = "throw", context.arg = record.arg);
        }
      };
    }(innerFn, self, context), generator;
  }

  function tryCatch(fn, obj, arg) {
    try {
      return {
        type: "normal",
        arg: fn.call(obj, arg)
      };
    } catch (err) {
      return {
        type: "throw",
        arg: err
      };
    }
  }

  exports.wrap = wrap;
  var ContinueSentinel = {};

  function Generator() {}

  function GeneratorFunction() {}

  function GeneratorFunctionPrototype() {}

  var IteratorPrototype = {};
  define(IteratorPrototype, iteratorSymbol, function () {
    return this;
  });
  var getProto = Object.getPrototypeOf,
      NativeIteratorPrototype = getProto && getProto(getProto(values([])));
  NativeIteratorPrototype && NativeIteratorPrototype !== Op && hasOwn.call(NativeIteratorPrototype, iteratorSymbol) && (IteratorPrototype = NativeIteratorPrototype);
  var Gp = GeneratorFunctionPrototype.prototype = Generator.prototype = Object.create(IteratorPrototype);

  function defineIteratorMethods(prototype) {
    ["next", "throw", "return"].forEach(function (method) {
      define(prototype, method, function (arg) {
        return this._invoke(method, arg);
      });
    });
  }

  function AsyncIterator(generator, PromiseImpl) {
    function invoke(method, arg, resolve, reject) {
      var record = tryCatch(generator[method], generator, arg);

      if ("throw" !== record.type) {
        var result = record.arg,
            value = result.value;
        return value && "object" == _typeof(value) && hasOwn.call(value, "__await") ? PromiseImpl.resolve(value.__await).then(function (value) {
          invoke("next", value, resolve, reject);
        }, function (err) {
          invoke("throw", err, resolve, reject);
        }) : PromiseImpl.resolve(value).then(function (unwrapped) {
          result.value = unwrapped, resolve(result);
        }, function (error) {
          return invoke("throw", error, resolve, reject);
        });
      }

      reject(record.arg);
    }

    var previousPromise;

    this._invoke = function (method, arg) {
      function callInvokeWithMethodAndArg() {
        return new PromiseImpl(function (resolve, reject) {
          invoke(method, arg, resolve, reject);
        });
      }

      return previousPromise = previousPromise ? previousPromise.then(callInvokeWithMethodAndArg, callInvokeWithMethodAndArg) : callInvokeWithMethodAndArg();
    };
  }

  function maybeInvokeDelegate(delegate, context) {
    var method = delegate.iterator[context.method];

    if (undefined === method) {
      if (context.delegate = null, "throw" === context.method) {
        if (delegate.iterator["return"] && (context.method = "return", context.arg = undefined, maybeInvokeDelegate(delegate, context), "throw" === context.method)) return ContinueSentinel;
        context.method = "throw", context.arg = new TypeError("The iterator does not provide a 'throw' method");
      }

      return ContinueSentinel;
    }

    var record = tryCatch(method, delegate.iterator, context.arg);
    if ("throw" === record.type) return context.method = "throw", context.arg = record.arg, context.delegate = null, ContinueSentinel;
    var info = record.arg;
    return info ? info.done ? (context[delegate.resultName] = info.value, context.next = delegate.nextLoc, "return" !== context.method && (context.method = "next", context.arg = undefined), context.delegate = null, ContinueSentinel) : info : (context.method = "throw", context.arg = new TypeError("iterator result is not an object"), context.delegate = null, ContinueSentinel);
  }

  function pushTryEntry(locs) {
    var entry = {
      tryLoc: locs[0]
    };
    1 in locs && (entry.catchLoc = locs[1]), 2 in locs && (entry.finallyLoc = locs[2], entry.afterLoc = locs[3]), this.tryEntries.push(entry);
  }

  function resetTryEntry(entry) {
    var record = entry.completion || {};
    record.type = "normal", delete record.arg, entry.completion = record;
  }

  function Context(tryLocsList) {
    this.tryEntries = [{
      tryLoc: "root"
    }], tryLocsList.forEach(pushTryEntry, this), this.reset(!0);
  }

  function values(iterable) {
    if (iterable) {
      var iteratorMethod = iterable[iteratorSymbol];
      if (iteratorMethod) return iteratorMethod.call(iterable);
      if ("function" == typeof iterable.next) return iterable;

      if (!isNaN(iterable.length)) {
        var i = -1,
            next = function next() {
          for (; ++i < iterable.length;) {
            if (hasOwn.call(iterable, i)) return next.value = iterable[i], next.done = !1, next;
          }

          return next.value = undefined, next.done = !0, next;
        };

        return next.next = next;
      }
    }

    return {
      next: doneResult
    };
  }

  function doneResult() {
    return {
      value: undefined,
      done: !0
    };
  }

  return GeneratorFunction.prototype = GeneratorFunctionPrototype, define(Gp, "constructor", GeneratorFunctionPrototype), define(GeneratorFunctionPrototype, "constructor", GeneratorFunction), GeneratorFunction.displayName = define(GeneratorFunctionPrototype, toStringTagSymbol, "GeneratorFunction"), exports.isGeneratorFunction = function (genFun) {
    var ctor = "function" == typeof genFun && genFun.constructor;
    return !!ctor && (ctor === GeneratorFunction || "GeneratorFunction" === (ctor.displayName || ctor.name));
  }, exports.mark = function (genFun) {
    return Object.setPrototypeOf ? Object.setPrototypeOf(genFun, GeneratorFunctionPrototype) : (genFun.__proto__ = GeneratorFunctionPrototype, define(genFun, toStringTagSymbol, "GeneratorFunction")), genFun.prototype = Object.create(Gp), genFun;
  }, exports.awrap = function (arg) {
    return {
      __await: arg
    };
  }, defineIteratorMethods(AsyncIterator.prototype), define(AsyncIterator.prototype, asyncIteratorSymbol, function () {
    return this;
  }), exports.AsyncIterator = AsyncIterator, exports.async = function (innerFn, outerFn, self, tryLocsList, PromiseImpl) {
    void 0 === PromiseImpl && (PromiseImpl = Promise);
    var iter = new AsyncIterator(wrap(innerFn, outerFn, self, tryLocsList), PromiseImpl);
    return exports.isGeneratorFunction(outerFn) ? iter : iter.next().then(function (result) {
      return result.done ? result.value : iter.next();
    });
  }, defineIteratorMethods(Gp), define(Gp, toStringTagSymbol, "Generator"), define(Gp, iteratorSymbol, function () {
    return this;
  }), define(Gp, "toString", function () {
    return "[object Generator]";
  }), exports.keys = function (object) {
    var keys = [];

    for (var key in object) {
      keys.push(key);
    }

    return keys.reverse(), function next() {
      for (; keys.length;) {
        var key = keys.pop();
        if (key in object) return next.value = key, next.done = !1, next;
      }

      return next.done = !0, next;
    };
  }, exports.values = values, Context.prototype = {
    constructor: Context,
    reset: function reset(skipTempReset) {
      if (this.prev = 0, this.next = 0, this.sent = this._sent = undefined, this.done = !1, this.delegate = null, this.method = "next", this.arg = undefined, this.tryEntries.forEach(resetTryEntry), !skipTempReset) for (var name in this) {
        "t" === name.charAt(0) && hasOwn.call(this, name) && !isNaN(+name.slice(1)) && (this[name] = undefined);
      }
    },
    stop: function stop() {
      this.done = !0;
      var rootRecord = this.tryEntries[0].completion;
      if ("throw" === rootRecord.type) throw rootRecord.arg;
      return this.rval;
    },
    dispatchException: function dispatchException(exception) {
      if (this.done) throw exception;
      var context = this;

      function handle(loc, caught) {
        return record.type = "throw", record.arg = exception, context.next = loc, caught && (context.method = "next", context.arg = undefined), !!caught;
      }

      for (var i = this.tryEntries.length - 1; i >= 0; --i) {
        var entry = this.tryEntries[i],
            record = entry.completion;
        if ("root" === entry.tryLoc) return handle("end");

        if (entry.tryLoc <= this.prev) {
          var hasCatch = hasOwn.call(entry, "catchLoc"),
              hasFinally = hasOwn.call(entry, "finallyLoc");

          if (hasCatch && hasFinally) {
            if (this.prev < entry.catchLoc) return handle(entry.catchLoc, !0);
            if (this.prev < entry.finallyLoc) return handle(entry.finallyLoc);
          } else if (hasCatch) {
            if (this.prev < entry.catchLoc) return handle(entry.catchLoc, !0);
          } else {
            if (!hasFinally) throw new Error("try statement without catch or finally");
            if (this.prev < entry.finallyLoc) return handle(entry.finallyLoc);
          }
        }
      }
    },
    abrupt: function abrupt(type, arg) {
      for (var i = this.tryEntries.length - 1; i >= 0; --i) {
        var entry = this.tryEntries[i];

        if (entry.tryLoc <= this.prev && hasOwn.call(entry, "finallyLoc") && this.prev < entry.finallyLoc) {
          var finallyEntry = entry;
          break;
        }
      }

      finallyEntry && ("break" === type || "continue" === type) && finallyEntry.tryLoc <= arg && arg <= finallyEntry.finallyLoc && (finallyEntry = null);
      var record = finallyEntry ? finallyEntry.completion : {};
      return record.type = type, record.arg = arg, finallyEntry ? (this.method = "next", this.next = finallyEntry.finallyLoc, ContinueSentinel) : this.complete(record);
    },
    complete: function complete(record, afterLoc) {
      if ("throw" === record.type) throw record.arg;
      return "break" === record.type || "continue" === record.type ? this.next = record.arg : "return" === record.type ? (this.rval = this.arg = record.arg, this.method = "return", this.next = "end") : "normal" === record.type && afterLoc && (this.next = afterLoc), ContinueSentinel;
    },
    finish: function finish(finallyLoc) {
      for (var i = this.tryEntries.length - 1; i >= 0; --i) {
        var entry = this.tryEntries[i];
        if (entry.finallyLoc === finallyLoc) return this.complete(entry.completion, entry.afterLoc), resetTryEntry(entry), ContinueSentinel;
      }
    },
    "catch": function _catch(tryLoc) {
      for (var i = this.tryEntries.length - 1; i >= 0; --i) {
        var entry = this.tryEntries[i];

        if (entry.tryLoc === tryLoc) {
          var record = entry.completion;

          if ("throw" === record.type) {
            var thrown = record.arg;
            resetTryEntry(entry);
          }

          return thrown;
        }
      }

      throw new Error("illegal catch attempt");
    },
    delegateYield: function delegateYield(iterable, resultName, nextLoc) {
      return this.delegate = {
        iterator: values(iterable),
        resultName: resultName,
        nextLoc: nextLoc
      }, "next" === this.method && (this.arg = undefined), ContinueSentinel;
    }
  }, exports;
}

module.exports = _regeneratorRuntime, module.exports.__esModule = true, module.exports["default"] = module.exports;
},{"./typeof.js":15}],14:[function(require,module,exports){
var arrayWithoutHoles = require("./arrayWithoutHoles.js");

var iterableToArray = require("./iterableToArray.js");

var unsupportedIterableToArray = require("./unsupportedIterableToArray.js");

var nonIterableSpread = require("./nonIterableSpread.js");

function _toConsumableArray(arr) {
  return arrayWithoutHoles(arr) || iterableToArray(arr) || unsupportedIterableToArray(arr) || nonIterableSpread();
}

module.exports = _toConsumableArray, module.exports.__esModule = true, module.exports["default"] = module.exports;
},{"./arrayWithoutHoles.js":5,"./iterableToArray.js":11,"./nonIterableSpread.js":12,"./unsupportedIterableToArray.js":16}],15:[function(require,module,exports){
function _typeof(obj) {
  "@babel/helpers - typeof";

  return (module.exports = _typeof = "function" == typeof Symbol && "symbol" == typeof Symbol.iterator ? function (obj) {
    return typeof obj;
  } : function (obj) {
    return obj && "function" == typeof Symbol && obj.constructor === Symbol && obj !== Symbol.prototype ? "symbol" : typeof obj;
  }, module.exports.__esModule = true, module.exports["default"] = module.exports), _typeof(obj);
}

module.exports = _typeof, module.exports.__esModule = true, module.exports["default"] = module.exports;
},{}],16:[function(require,module,exports){
var arrayLikeToArray = require("./arrayLikeToArray.js");

function _unsupportedIterableToArray(o, minLen) {
  if (!o) return;
  if (typeof o === "string") return arrayLikeToArray(o, minLen);
  var n = Object.prototype.toString.call(o).slice(8, -1);
  if (n === "Object" && o.constructor) n = o.constructor.name;
  if (n === "Map" || n === "Set") return Array.from(o);
  if (n === "Arguments" || /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(n)) return arrayLikeToArray(o, minLen);
}

module.exports = _unsupportedIterableToArray, module.exports.__esModule = true, module.exports["default"] = module.exports;
},{"./arrayLikeToArray.js":4}],17:[function(require,module,exports){
// TODO(Babel 8): Remove this file.

var runtime = require("../helpers/regeneratorRuntime")();
module.exports = runtime;

// Copied from https://github.com/facebook/regenerator/blob/main/packages/runtime/runtime.js#L736=
try {
  regeneratorRuntime = runtime;
} catch (accidentalStrictMode) {
  if (typeof globalThis === "object") {
    globalThis.regeneratorRuntime = runtime;
  } else {
    Function("r", "regeneratorRuntime = r")(runtime);
  }
}

},{"../helpers/regeneratorRuntime":13}]},{},[2])
//# sourceMappingURL=unzer-express-buttons.js.map
