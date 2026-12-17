import { INetwork, ITransaction } from "@/types/generated";
import { TransactionMethod } from "@/models/TransactionMethod";
import { UnitConverter } from "@arkecosystem/typescript-crypto";
import BigNumber, { toFloat } from "@/utils/big-number";

export class Transaction {
    method: TransactionMethod;

    constructor(data: ITransaction, network: INetwork) {
        Object.assign(this, data);

        this.method = new TransactionMethod(data, network);

        if (data.validatorRegistration) {
            this.validatorRegistration = Transaction.make(data.validatorRegistration, network);
        }
    }

    static make(data: ITransaction, network: INetwork): Transaction {
        return new Transaction(data, network);
    }

    static fromArray(data: ITransaction[], network: INetwork): Transaction[] {
        return data.map((item) => Transaction.make(item, network));
    }

    get hasFailed(): boolean {
        return this.status === false;
    }

    isSent(address: string): boolean {
        return this.from === address;
    }

    isReceived(address: string): boolean {
        return this.to === address;
    }

    isSentToSelf(address: string): boolean {
        if (!this.method.isTransfer && !this.method.isTokenTransfer) {
            return false;
        }

        if (!this.isSent(address)) {
            return false;
        }

        if (!this.method.isMultiPayment && address !== this.to) {
            return false;
        }

        return true;
    }

    get amount(): number {
        if (!this.method.isMultiPayment) {
            return UnitConverter.formatUnits(this.value, "ark").toNumber();
        }

        if (this.multiPaymentTotal) {
            return UnitConverter.formatUnits(this.multiPaymentTotal, "ark").toNumber();
        }

        let amount = new BigNumber(0);
        for (const recipient of this.multiPaymentRecipients) {
            amount = amount.plus(recipient.amount);
        }

        return toFloat(amount);
    }

    get amountForItself(): number {
        if (!this.method.isMultiPayment) {
            return 0;
        }

        const sender = this.sender;
        const recipients = this.multiPaymentRecipients.filter(function (recipient): boolean {
            return sender !== null && sender.address.toLowerCase() === recipient.address.toLowerCase();
        });

        let amount = new BigNumber(0);
        for (const recipient of recipients) {
            amount = amount.plus(recipient.amount);
        }

        return toFloat(amount);
    }

    get amountExcludingItself(): number {
        if (!this.method.isMultiPayment) {
            return 0;
        }

        const sender = this.sender;
        const recipients = this.multiPaymentRecipients.filter(function (recipient): boolean {
            return sender === null || sender.address.toLowerCase() !== recipient.address.toLowerCase();
        });

        let amount = new BigNumber(0);
        for (const recipient of recipients) {
            amount = amount.plus(recipient.amount);
        }

        return toFloat(amount);
    }

    // TODO: rename to `valueWithFee`
    get amountWithFee(): number {
        return toFloat(this.value) + this.fee;
    }

    amountReceived(address?: string): number {
        if (!this.method.isMultiPayment || !address) {
            return this.amount;
        }

        const results = this.multiPaymentRecipients.filter(function (recipient): boolean {
            return address.toLowerCase() === recipient.address.toLowerCase();
        });

        let amount = new BigNumber(0);
        for (const recipient of results) {
            amount = amount.plus(recipient.amount);
        }

        return toFloat(amount);
    }

    get fee(): number {
        const gasPrice = new BigNumber(this.gas_price).multipliedBy(this.gas_used);

        return UnitConverter.formatUnits(gasPrice.toString(), "ark").toNumber();
    }

    fiatRate(currency: string): number {
        return (this.exchangeRates as Record<string, number>)[currency] ?? 0;
    }

    amountFiat(currency: string): number {
        return this.amount * this.fiatRate(currency);
    }

    amountReceivedFiat(currency: string, address?: string): number {
        return this.amountReceived(address) * this.fiatRate(currency);
    }

    feeFiat(currency: string): number {
        return this.fee * this.fiatRate(currency);
    }

    totalFiat(currency: string): number {
        return this.amountWithFee * this.fiatRate(currency);
    }
}

export interface Transaction extends ITransaction {
    validatorRegistration: Transaction | null;
}
