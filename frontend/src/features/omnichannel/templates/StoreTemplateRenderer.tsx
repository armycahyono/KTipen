import React from 'react';
import { DefaultClassicTemplate } from './DefaultClassicTemplate';
import {
  resolveStoreTemplate,
  resolveTemplateCustomization,
} from './templateRegistry';
import { StorefrontEngineProps } from './types';
import { getStorefrontFontClass, getStorefrontThemeStyle } from '../storefront-ds';

interface TemplateErrorBoundaryState {
  hasError: boolean;
}

class TemplateErrorBoundary extends React.Component<
  { fallback: React.ReactNode; children: React.ReactNode },
  TemplateErrorBoundaryState
> {
  constructor(props: { fallback: React.ReactNode; children: React.ReactNode }) {
    super(props);
    this.state = { hasError: false };
  }

  static getDerivedStateFromError(): TemplateErrorBoundaryState {
    return { hasError: true };
  }

  render() {
    if (this.state.hasError) {
      return this.props.fallback;
    }
    return this.props.children;
  }
}

type StoreTemplateRendererProps = Omit<
  StorefrontEngineProps,
  'templateMeta' | 'customization'
>;

export const StoreTemplateRenderer: React.FC<StoreTemplateRendererProps> = (engineProps) => {
  const { bundle } = engineProps;

  const { template } = resolveStoreTemplate(
    bundle.template?.key,
    bundle.template?.version
  );

  const customization = resolveTemplateCustomization(
    template,
    bundle.customization,
    bundle.store
  );

  const TemplateComponent = template.component;

  const fallbackElement = (
    <DefaultClassicTemplate
      {...engineProps}
      templateMeta={template}
      customization={customization}
    />
  );

  const themeStyle = getStorefrontThemeStyle(customization, bundle.store);
  const fontClass = getStorefrontFontClass(customization.font_preference);

  return (
    <div className={`sf-root min-h-screen ${fontClass}`} style={themeStyle}>
      <TemplateErrorBoundary fallback={fallbackElement}>
        <TemplateComponent
          {...engineProps}
          templateMeta={template}
          customization={customization}
        />
      </TemplateErrorBoundary>
    </div>
  );
};
