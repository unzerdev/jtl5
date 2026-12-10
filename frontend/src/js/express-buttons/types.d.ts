export interface GooglePayTransactionInfo {
    currencyCode: string;
    countryCode: string;
    totalPrice: string;
}

export interface GooglePayOptions {
    gatewayMerchantId: string;
    merchantInfo: object;
    transactionInfo: GooglePayTransactionInfo;
    buttonOptions: {
        buttonColor: string,
        buttonSize: string;
    };
    allowedCardNetworks: string[];
    allowCreditCards: boolean;
    allowPrepaidCards: boolean;
}

export interface ApplePayOptions {
    countryCode: string;
    currencyCode: string;
    supportedNetworks: string[];
    merchantCapabilities: string[];
    total: {
        label: string;
        amount: string | number;
    };
}

export interface ExpressButtonsOptions {
    googlePay: GooglePayOptions | null;
    applePay: ApplePayOptions | null;
    /** Exposed keypair of the current Unzer connection */
    keyPairConfig: object | null;
    urls: {
        paypal: string | null;
        googlePay: string | null;
        applePay: string | null;
    };
}

export interface UnzerSubmitResult {
    submitResponse?: {
        success: boolean;
        data: {
            id: string;
        };
    };
}

/**
 * The <unzer-payment> web component from the Unzer UI components.
 */
export interface UnzerPaymentElement extends HTMLElement {
    setMerchantConfigData(config: object): void;
    setGooglePayData(data: object): void;
    setApplePayData(data: object): void;
    submit(): Promise<UnzerSubmitResult>;
}
