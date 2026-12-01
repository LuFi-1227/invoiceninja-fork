/**
 * Invoice Ninja (https://invoiceninja.com).
 *
 * @link https://github.com/invoiceninja/invoiceninja source repository
 *
 * @copyright Copyright (c) 2022. Invoice Ninja LLC (https://invoiceninja.com)
 *
 * @license https://www.elastic.co/licensing/elastic-license
 */

import { numericFormatter } from 'react-number-format';
import { useCurrentCompany } from './useCurrentCompany';
import { useResolveCountry } from './useResolveCountry';
import { useResolveCurrency } from './useResolveCurrency';
import { useUserNumberPrecision } from './useUserNumberPrecision';

export function useNumericFormatter() {
  const company = useCurrentCompany();
  const resolveCountry = useResolveCountry();
  const resolveCurrency = useResolveCurrency();
  const userNumberPrecision = useUserNumberPrecision();

  const companyCountry = resolveCountry(company?.settings?.country_id || '');
  const companyCurrency = resolveCurrency(company?.settings?.currency_id || '');

  const getDecimalSeparator = (currentDecimalSeparator: string | undefined) => {
    if (currentDecimalSeparator) {
      return currentDecimalSeparator;
    }

    if (company?.use_comma_as_decimal_place) {
      return ',';
    }

    if (companyCountry?.decimal_separator?.length) {
      return companyCountry.decimal_separator;
    }

    if (companyCurrency?.decimal_separator?.length) {
      return companyCurrency.decimal_separator;
    }

    return '.';
  };

  const getThousandSeparator = (
    currentThousandSeparator: string | undefined,
    currentDecimalSeparator?: string
  ) => {
    if (currentThousandSeparator) {
      return currentThousandSeparator;
    }

    if (company?.use_comma_as_decimal_place) {
      return '.';
    }

    const decimal = getDecimalSeparator(currentDecimalSeparator);
    let thousand = ',';

    if (companyCountry?.thousand_separator?.length) {
      thousand = companyCountry.thousand_separator;
    } else if (companyCurrency?.thousand_separator?.length) {
      thousand = companyCurrency.thousand_separator;
    }

    if (thousand === decimal) {
      return decimal === ',' ? '.' : ',';
    }

    return thousand;
  };

  return (
    numStr: string,
    thousandSeparator?: string,
    decimalSeparator?: string,
    precision?: number
  ) => {
    return numericFormatter(numStr.replaceAll(',', ''), {
      thousandSeparator: getThousandSeparator(
        thousandSeparator,
        decimalSeparator
      ),
      decimalSeparator: getDecimalSeparator(decimalSeparator),
      decimalScale: precision || userNumberPrecision,
    });
  };
}
