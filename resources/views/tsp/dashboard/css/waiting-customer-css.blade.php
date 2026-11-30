<style>
    .waiting-customer-card {
        height: 300px !important;
    }

    .waiting-customer-card .card-body {
        padding: 10px 12px;
    }

    .waiting-customer-chart {
        min-height: 190px;
    }

    .waiting-customer-title {
        font-size: 11px;
        font-weight: 600;
        color: #17365d;

        margin-bottom: 8px;
    }

    .waiting-customer-list {
        display: flex;
        flex-direction: column;
        gap: 7px;
    }

    .waiting-customer-item {
        display: flex;
        align-items: center;

        gap: 8px;

        font-size: 10px;
        color: #536174;

        line-height: 1.2;
    }

    .waiting-customer-dot {
        width: 8px;
        height: 8px;

        min-width: 8px;

        border-radius: 50%;
    }

    .waiting-customer-name {
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;

        flex: 1;
    }

    /*SLA*/

    .sla-title {
        font-size: 12px;
        font-weight: 600;

        color: #17365d;

        margin-top: 10px;
        margin-bottom: 6px;
    }

    .sla-card-negotiation {
        min-height: 70px;

        border: 1px solid #edf0f4;
        border-radius: 6px;

        padding: 7px;

        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    .sla-label {
        font-size: 10px;
        color: #536174;

        max-width: 200px;
        line-height: 1.2;
    }

    .sla-progress-wrapper {
        display: flex;
        align-items: center;
        justify-content: center;
    }


    /* Circle */

    .sla-circle {
        width: 52px;
        height: 52px;

        border-radius: 50%;

        display: flex;
        align-items: center;
        justify-content: center;

        position: relative;

        font-size: 12px;
        font-weight: 600;
    }

    .sla-circle::before {
        content: "";

        position: absolute;

        width: 42px;
        height: 42px;

        border-radius: 50%;

        background: #ffffff;
    }

    .sla-circle span {
        position: relative;
        z-index: 1;
    }

    .negotiation-sla {
        background: conic-gradient(#2196f3 0deg,
                #2196f3 0deg,
                #e8edf3 0deg);

        color: #17365d;
    }
</style>
