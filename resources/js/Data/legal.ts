export type LegalDocumentKey = 'terms' | 'privacy';

export interface LegalSection {
    title: string;
    body: string;
}

export interface LegalDocument {
    title: string;
    updated: string;
    sections: LegalSection[];
}

export const legalDocuments: Record<LegalDocumentKey, LegalDocument> = {
    privacy: {
        title: 'Privacy Policy',
        updated: 'December 18, 2026',
        sections: [
            {
                title: 'Your trust matters',
                body: 'Kima Gifts collects only the information needed to provide gifts, surprises, payments, delivery, and customer support. This includes buyer and recipient contact details, delivery information, order history, support messages, and payment references. Chapa processes online payment credentials; Kima does not store full card numbers. For an agreed offline payment, we store its reference and the staff verification note, not full account credentials.',
            },
            {
                title: 'How we use information',
                body: 'We use your information to fulfill orders, coordinate with artists and delivery partners, send service updates, prevent fraud, provide support, and meet legal obligations. We do not sell personal information. Captured moments are published only with explicit customer consent.',
            },
            {
                title: 'Your choices',
                body: 'You may request access, correction, export, or deletion of your personal information by contacting hello@kimagifts.com with the subject “Privacy request.” Some transaction records may be retained where required for accounting, fraud prevention, or law.',
            },
        ],
    },
    terms: {
        title: 'Terms of Service',
        updated: 'December 18, 2026',
        sections: [
            {
                title: 'Orders and confirmation',
                body: 'An order is accepted after payment and operational confirmation. Artist appearances and specific delivery windows are subject to availability. We will contact you promptly if a requested detail cannot be fulfilled and agree on an alternative or refund where appropriate.',
            },
            {
                title: 'Delivery and recipient details',
                body: 'The buyer is responsible for accurate recipient and delivery information. Please provide a reachable phone number and useful landmarks. Perishable gifts should have someone available during the selected window.',
            },
            {
                title: 'Payments and cancellations',
                body: 'Online payments are processed securely by Chapa in ETB or USD. When Kima explicitly agrees to an offline method, staff record the payment only after independently verifying its reference; that offline payment is not processed by Chapa. Cancellation eligibility depends on preparation and artist commitments already made. Approved refunds are returned through the original payment method. Clearly marked local demo payments are simulations only, do not call Chapa, and never represent a real charge or purchase.',
            },
        ],
    },
};
